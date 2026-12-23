<?php

// Xendit adapter against faked HTTP (request shapes from docs.xendit.co, Dec 2026). This is NOT a sandbox test:
// whether Xendit expects whole rupiah or minor units, and the exact webhook bodies, must be verified in the sandbox.

use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Infrastructure\Gateway\CheckoutRequest;
use App\Modules\Payment\Infrastructure\Gateway\PaymentGateway;
use App\Modules\Payment\Infrastructure\Gateway\RefundCommand;
use App\Modules\Payment\Infrastructure\Gateway\RefundOutcome;
use App\Modules\Payment\Infrastructure\Gateway\SessionState;
use App\Modules\Payment\Infrastructure\Gateway\XenditGateway;
use App\Modules\Payment\Models\PaymentTransaction;
use App\Modules\Payment\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function xendit(): XenditGateway
{
    return new XenditGateway('https://api.xendit.test', 'xnd_development_secret', 'cb-token-123', '2024-11-11', 5);
}

it('creates a payment session with a neutral description', function () {
    Http::fake(['api.xendit.test/sessions' => Http::response([
        'payment_session_id' => 'ps-abc', 'payment_link_url' => 'https://checkout.xendit.test/ps-abc', 'status' => 'ACTIVE',
        'expires_at' => '2027-03-01T00:15:00Z',
    ], 201)]);

    $session = xendit()->createSession(new CheckoutRequest('txn-1', 25000000, 'IDR', 'ID', 'Pembayaran layanan', CarbonImmutable::parse('2027-03-01T00:15:00Z')));

    expect($session->ref)->toBe('ps-abc')->and($session->checkoutUrl)->toBe('https://checkout.xendit.test/ps-abc');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r['reference_id'] === 'txn-1' && $r['session_type'] === 'PAY' && $r['mode'] === 'PAYMENT_LINK'
        && $r['amount'] === 250000 && $r['currency'] === 'IDR' && $r['country'] === 'ID'
        && $r['description'] === 'Pembayaran layanan'
        && str_starts_with($r->header('Authorization')[0], 'Basic '.base64_encode('xnd_development_secret:')));
});

it('maps session states and refund outcomes', function () {
    Http::fake([
        'api.xendit.test/sessions/ps-1' => Http::response(['status' => 'COMPLETED', 'payment_id' => 'py-9']),
        'api.xendit.test/sessions/ps-2' => Http::response(['status' => 'EXPIRED']),
        'api.xendit.test/v3/refunds' => Http::sequence()
            ->push(['refund_id' => 'rfd-1', 'status' => 'SUCCEEDED'], 201)
            ->push(['error_code' => 'PAYMENT_METHOD_NOT_SUPPORTED'], 400),
    ]);

    expect(xendit()->fetchSession('ps-1'))->status->toBe(SessionState::COMPLETED)->paymentId->toBe('py-9')
        ->and(xendit()->fetchSession('ps-2')->status)->toBe(SessionState::EXPIRED);

    $cmd = new RefundCommand('RF-1', 'py-9', 12500000, 'IDR', 'CANCELLATION');
    expect(xendit()->refund($cmd)->status)->toBe(RefundOutcome::SUCCEEDED)
        ->and(xendit()->refund($cmd))->status->toBe(RefundOutcome::UNSUPPORTED)->failureCode->toBe('PAYMENT_METHOD_NOT_SUPPORTED');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v3/refunds') && $r->header('api-version')[0] === '2024-11-11' && $r['amount'] === 125000);
});

it('refuses amounts that are not whole currency units', function () {
    expect(fn () => xendit()->createSession(new CheckoutRequest('t', 25000050, 'IDR', 'ID', 'x', CarbonImmutable::now())))
        ->toThrow(InvalidArgumentException::class);
});

it('verifies the callback token in constant time and rejects a missing token', function () {
    expect(xendit()->verifyWebhook('cb-token-123'))->toBeTrue()
        ->and(xendit()->verifyWebhook('cb-token-12'))->toBeFalse()
        ->and(xendit()->verifyWebhook(null))->toBeFalse()
        ->and((new XenditGateway('https://x', 's', null, 'v', 5))->verifyWebhook(''))->toBeFalse();
});

describe('webhook endpoint', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->travelTo(marketplaceNow());
        $this->app->instance(PaymentGateway::class, xendit());
    });

    it('rejects a forged webhook (#7)', function () {
        $this->postJson('/api/v1/payments/xendit/webhook', ['event' => 'payment_session.completed', 'data' => ['payment_session_id' => 'ps-x']], ['x-callback-token' => 'wrong'])
            ->assertStatus(401);
        $this->postJson('/api/v1/payments/xendit/webhook', ['event' => 'payment_session.completed', 'data' => ['payment_session_id' => 'ps-x']])
            ->assertStatus(401);
        expect(WebhookEvent::query()->count())->toBe(0);
    });

    it('confirms a payment from the API, not from the webhook body, and deduplicates (#7)', function () {
        Http::fake([
            'api.xendit.test/sessions' => Http::response(['payment_session_id' => 'ps-live', 'payment_link_url' => 'https://checkout.xendit.test/ps-live', 'status' => 'ACTIVE'], 201),
            'api.xendit.test/sessions/ps-live' => Http::sequence()
                ->push(['status' => 'ACTIVE'])                              // body says completed, API says not yet
                ->push(['status' => 'COMPLETED', 'payment_id' => 'py-live']),
        ]);
        $s = heldAppointment($this);
        startCheckout($this, $s['client'], $s['appointment'])->assertCreated()->assertJsonPath('data.checkout_url', 'https://checkout.xendit.test/ps-live');

        $body = ['event' => 'payment_session.completed', 'business_id' => 'b', 'created' => '2027-03-01T00:01:00Z', 'data' => ['payment_session_id' => 'ps-live']];
        $this->postJson('/api/v1/payments/xendit/webhook', $body, ['x-callback-token' => 'cb-token-123'])->assertOk();
        expect(PaymentTransaction::query()->sole()->status->value)->toBe('pending');

        // A retry of the same event is ignored; the scheduled sync (or a later event) picks up the real state.
        $this->postJson('/api/v1/payments/xendit/webhook', $body, ['x-callback-token' => 'cb-token-123'])->assertOk();
        expect(WebhookEvent::query()->count())->toBe(1);
        $this->travel(3)->minutes();
        app(PaymentProcessor::class)->syncStale();

        expect(PaymentTransaction::query()->sole())->status->value->toBe('paid')->gateway_payment_id->toBe('py-live');
        $this->actingAs($s['client'], 'sanctum')->getJson('/api/v1/appointments/'.$s['appointment'])->assertJsonPath('data.status', 'confirmed');
    });
});

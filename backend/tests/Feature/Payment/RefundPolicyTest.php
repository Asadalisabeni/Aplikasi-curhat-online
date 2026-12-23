<?php

// Refund and cancellation policy (DL-005, payment-and-commission §7).

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode;
use App\Modules\Payment\Application\Refunds;
use App\Modules\Payment\Domain\RefundCase;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\Refund;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow()); // the session starts 26 hours later
});

function cancelAsClient($test, array $s)
{
    return $test->actingAs($s['client'], 'sanctum')->postJson('/api/v1/appointments/'.$s['appointment'].'/cancel', ['reason' => 'Berhalangan'], ['Idempotency-Key' => idempotencyKey()]);
}

it('refunds 100 % when the client cancels at least 24 hours ahead', function () {
    $s = paidAppointment($this);
    cancelAsClient($this, $s)->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(Refund::query()->sole())->case->value->toBe('client_cancelled_early')->amount_minor->toBe(25000000)
        ->professional_part_minor->toBe(22500000)->platform_part_minor->toBe(2500000)
        ->and(Order::query()->sole()->status->value)->toBe('refunded')
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalPending, 'IDR', $s['pro']['profile']->id))->toBe(0)
        ->and(app(Ledger::class)->balance(AccountCode::CommissionRevenue, 'IDR'))->toBe(0);
});

it('refunds 50 % on a late client cancellation and keeps the rest split 90:10', function () {
    $s = paidAppointment($this);
    $this->travel(4)->hours(); // 22 hours before the start
    cancelAsClient($this, $s)->assertOk();

    $order = Order::query()->sole();
    expect(Refund::query()->sole())->case->value->toBe('client_cancelled_late')->amount_minor->toBe(12500000)
        ->and($order->status->value)->toBe('partially_refunded')
        ->and($order->completion_reason)->toBe('client_cancelled_late')
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalPending, 'IDR', $s['pro']['profile']->id))->toBe(11250000)
        ->and(app(Ledger::class)->balance(AccountCode::CommissionRevenue, 'IDR'))->toBe(1250000);
});

it('refunds 100 % when the professional cancels', function () {
    $s = paidAppointment($this);
    $this->travel(20)->hours(); // even close to the start
    $this->actingAs($s['pro']['user'], 'sanctum')->postJson('/api/v1/pro/appointments/'.$s['appointment'].'/cancel', ['reason' => 'Sakit mendadak'], ['Idempotency-Key' => idempotencyKey()])->assertOk();

    expect(Refund::query()->sole())->case->value->toBe('professional_cancelled')->amount_minor->toBe(25000000);
});

it('sends the refund to the gateway through the outbox and books the payout', function () {
    $s = paidAppointment($this);
    cancelAsClient($this, $s)->assertOk();
    $this->artisan('outbox:relay')->assertSuccessful();

    expect(Refund::query()->sole()->status->value)->toBe('succeeded')
        ->and(app(Ledger::class)->balance(AccountCode::RefundPayable, 'IDR'))->toBe(0)
        ->and(app(Ledger::class)->balance(AccountCode::GatewayClearing, 'IDR'))->toBe(0);
});

it('queues a manual transfer when the payment method cannot be refunded online', function () {
    Cache::put('fakepay:refund-mode', 'unsupported');
    $s = paidAppointment($this);
    cancelAsClient($this, $s)->assertOk();
    $this->artisan('outbox:relay')->assertSuccessful();

    $refund = Refund::query()->sole();
    expect($refund->status->value)->toBe('manual_required');

    $finance = User::factory()->create()->assignRole('finance_admin');
    app(Refunds::class)->completeManually($refund, 'TRF-0001', $finance->id);

    expect($refund->refresh()->status->value)->toBe('completed_manually')
        ->and(app(Ledger::class)->balance(AccountCode::RefundPayable, 'IDR'))->toBe(0)
        ->and(app(Ledger::class)->balance(AccountCode::Bank, 'IDR'))->toBe(-25000000); // until the settlement is recorded
});

it('never refunds more than was paid', function () {
    $s = paidAppointment($this);
    $order = Order::query()->sole();
    $finance = User::factory()->create()->assignRole('finance_admin');
    app(Refunds::class)->create($order, 20000000, RefundCase::Manual, 'Gangguan teknis', $finance->id);

    expect(fn () => app(Refunds::class)->create($order->refresh(), 5000001, RefundCase::Manual, 'Lagi', $finance->id))
        ->toThrow(DomainProblem::class);
    app(Refunds::class)->create($order->refresh(), 5000000, RefundCase::Manual, 'Sisa', $finance->id);
    expect($order->refresh()->status->value)->toBe('refunded')->and($order->refunded_minor)->toBe(25000000)
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalPending, 'IDR', $s['pro']['profile']->id))->toBe(0);
});

it('does not refund an appointment that was never paid', function () {
    $s = heldAppointment($this);
    cancelAsClient($this, $s)->assertOk();
    expect(Refund::query()->count())->toBe(0);
});

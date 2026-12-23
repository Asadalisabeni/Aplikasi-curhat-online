<?php

// Critical business test #7: the user can pay; double and late payments are refunded; webhooks are verified.

use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode;
use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Infrastructure\Gateway\FakeGateway;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PaymentTransaction;
use App\Modules\Payment\Models\Refund;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

it('takes the client from a held slot to a confirmed, paid appointment (#7)', function () {
    $s = heldAppointment($this);

    $res = startCheckout($this, $s['client'], $s['appointment'])->assertCreated()
        ->assertJsonPath('data.order_status', 'pending_payment')
        ->assertJsonPath('data.payment_status', 'pending')
        ->assertJsonPath('data.currency', 'IDR');
    expect($res->json('data.checkout_url'))->toStartWith(config('app.url').'/fake-pay/')
        ->and(Appointment::query()->find($s['appointment'])->status->value)->toBe('pending_payment');

    payFor($s['appointment']);

    $this->getJson('/api/v1/appointments/'.$s['appointment'].'/payment')->assertOk()
        ->assertJsonPath('data.order_status', 'paid')->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.checkout_url', null);
    $this->getJson('/api/v1/appointments/'.$s['appointment'])->assertJsonPath('data.status', 'confirmed');

    $ledger = app(Ledger::class);
    expect($ledger->balance(AccountCode::GatewayClearing, 'IDR'))->toBe(25000000)
        ->and($ledger->balance(AccountCode::ProfessionalPending, 'IDR', $s['pro']['profile']->id))->toBe(22500000)
        ->and($ledger->balance(AccountCode::CommissionRevenue, 'IDR'))->toBe(2500000);
});

it('returns the same payment page when checkout is repeated', function () {
    $s = heldAppointment($this);
    $first = startCheckout($this, $s['client'], $s['appointment'])->assertCreated();
    $again = startCheckout($this, $s['client'], $s['appointment'])->assertCreated();

    expect($again->json('data.checkout_url'))->toBe($first->json('data.checkout_url'))
        ->and(PaymentTransaction::query()->count())->toBe(1)
        ->and(Order::query()->count())->toBe(1);
});

it('processes the same payment notification any number of times without double counting', function () {
    $s = paidAppointment($this);
    $txn = PaymentTransaction::query()->sole();
    app(PaymentProcessor::class)->sync($txn);
    app(PaymentProcessor::class)->sync($txn->refresh());

    expect(app(Ledger::class)->balance(AccountCode::GatewayClearing, 'IDR'))->toBe(25000000);
});

it('lets only the booking client pay', function () {
    $s = heldAppointment($this);
    startCheckout($this, User::factory()->create(), $s['appointment'])->assertNotFound();
    expect(Order::query()->count())->toBe(0);
});

it('releases the slot when the payment expires unpaid', function () {
    $s = heldAppointment($this);
    startCheckout($this, $s['client'], $s['appointment'])->assertCreated();
    $txn = PaymentTransaction::query()->sole();
    FakeGateway::expire((string) $txn->gateway_ref);
    app(PaymentProcessor::class)->sync($txn);

    expect($txn->refresh()->status->value)->toBe('expired')
        ->and(Order::query()->sole()->status->value)->toBe('expired')
        ->and(Appointment::query()->find($s['appointment'])->status->value)->toBe('expired');
    // Someone else can now book the slot.
    heldAppointment($this, $s['pro']);
});

it('refunds a payment that arrives after the slot was released', function () {
    $s = heldAppointment($this);
    startCheckout($this, $s['client'], $s['appointment'])->assertCreated();
    $this->travel(20)->minutes();
    $this->artisan('schedule:run')->assertSuccessful(); // hold expiry job releases the slot
    expect(Appointment::query()->find($s['appointment'])->status->value)->toBe('expired');

    payFor($s['appointment']);

    expect(Order::query()->sole())->status->value->toBe('refunded')
        ->and(Refund::query()->sole())->case->value->toBe('late_payment')->amount_minor->toBe(25000000)
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalPending, 'IDR', $s['pro']['profile']->id))->toBe(0);
});

it('refunds a second successful payment for the same order', function () {
    $s = heldAppointment($this);
    startCheckout($this, $s['client'], $s['appointment'])->assertCreated();
    $first = PaymentTransaction::query()->sole();
    // A second session (e.g. the app retried after the first page expired locally) that also gets paid.
    $second = PaymentTransaction::query()->create([
        'order_id' => $first->order_id, 'gateway' => 'fake', 'gateway_ref' => 'fake_ps_second', 'currency' => 'IDR',
        'amount_minor' => 25000000, 'status' => 'pending', 'expires_at' => now()->addMinutes(15),
    ]);
    FakeGateway::complete((string) $first->gateway_ref);
    FakeGateway::complete('fake_ps_second');
    app(PaymentProcessor::class)->sync($first);
    app(PaymentProcessor::class)->sync($second);

    expect($second->refresh()->status->value)->toBe('duplicate')
        ->and(Order::query()->sole()->status->value)->toBe('paid')
        ->and(Refund::query()->sole())->case->value->toBe('duplicate_payment')->professional_part_minor->toBe(0)
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalPending, 'IDR', $s['pro']['profile']->id))->toBe(22500000)
        ->and(app(Ledger::class)->balance(AccountCode::RefundPayable, 'IDR'))->toBe(25000000);
});

it('never puts health information in the payment description', function () {
    $s = heldAppointment($this);
    startCheckout($this, $s['client'], $s['appointment'])->assertCreated();

    expect(config('payments.statement_description'))->not->toMatch('/psiko|konsul|mental|terapi|psych|therap/i');
});

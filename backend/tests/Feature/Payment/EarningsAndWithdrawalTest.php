<?php

// Critical business tests #9 (professional income recorded correctly), #12 (request a withdrawal),
// #13 (finance processes the payout) and #14 (audit trail of every transaction).

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode;
use App\Modules\Payment\Application\Earnings;
use App\Modules\Payment\Application\Settlements;
use App\Modules\Payment\Application\Withdrawals;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\StatusChange;
use App\Modules\Payment\Models\WithdrawalRequest;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

/** Paid, delivered and past the 3-day dispute window: Rp225.000 available. */
function availableEarnings($test): array
{
    $s = paidAppointment($test);
    $test->travelTo(marketplaceNow()->addHours(27));
    completeSession($s);
    $test->travel(3)->days();
    $test->travel(1)->minutes();
    app(Earnings::class)->releaseDue();

    return $s;
}

function savePayout($test, User $pro): void
{
    $test->actingAs($pro, 'sanctum')->putJson('/api/v1/pro/payout-account', [
        'bank_code' => 'BCA', 'account_number' => '1234567890', 'account_holder_name' => 'Dr. Contoh',
    ])->assertOk()->assertJsonPath('data.account_last4', '7890')->assertJsonMissing(['account_number' => '1234567890']);
}

it('records the professional income as pending, then available after the dispute window (#9)', function () {
    $s = paidAppointment($this);
    $pro = $s['pro']['user'];

    $this->actingAs($pro, 'sanctum')->getJson('/api/v1/pro/earnings')->assertOk()
        ->assertJsonPath('data.balances.pending', 22500000)->assertJsonPath('data.balances.available', 0)
        ->assertJsonPath('data.orders.0.gross_minor', 25000000)
        ->assertJsonPath('data.orders.0.platform_fee_minor', 2500000)
        ->assertJsonPath('data.orders.0.professional_amount_minor', 22500000);

    $this->travelTo(marketplaceNow()->addHours(27));
    completeSession($s);
    $this->travel(2)->days();
    expect(app(Earnings::class)->releaseDue())->toBe(0);
    $this->travel(1)->days();
    $this->travel(1)->minutes();
    expect(app(Earnings::class)->releaseDue())->toBe(1)->and(app(Earnings::class)->releaseDue())->toBe(0);

    $this->actingAs($pro, 'sanctum')->getJson('/api/v1/pro/earnings')
        ->assertJsonPath('data.balances.pending', 0)->assertJsonPath('data.balances.available', 22500000);
});

it('holds earnings for review when a session was ended for safety reasons', function () {
    $s = paidAppointment($this);
    $this->travelTo(marketplaceNow()->addHours(27));
    completeSession($s, 'safety');
    $this->travel(10)->days();
    app(Earnings::class)->releaseDue();

    $order = Order::query()->sole();
    expect($order->review_required)->toBeTrue()->and($order->earnings_released_at)->toBeNull();

    app(Earnings::class)->releaseReviewed($order, User::factory()->create()->assignRole('finance_admin')->id);
    expect(app(Ledger::class)->balance(AccountCode::ProfessionalAvailable, 'IDR', $s['pro']['profile']->id))->toBe(22500000);
});

it('lets a professional request a withdrawal of available money (#12)', function () {
    $s = availableEarnings($this);
    $pro = $s['pro']['user'];
    savePayout($this, $pro);
    $this->travel(25)->hours(); // payout account cooling-off

    $this->actingAs($pro, 'sanctum')->postJson('/api/v1/pro/withdrawals', ['amount_minor' => 20000000], ['Idempotency-Key' => idempotencyKey()])
        ->assertCreated()->assertJsonPath('data.status', 'requested')->assertJsonPath('data.account_last4', '7890');

    $this->getJson('/api/v1/pro/earnings')->assertJsonPath('data.balances.available', 2500000)->assertJsonPath('data.balances.reserved', 20000000);
    $this->getJson('/api/v1/pro/withdrawals')->assertJsonCount(1, 'data');
});

it('enforces the withdrawal rules (#12)', function () {
    $s = availableEarnings($this);
    $pro = $s['pro']['user'];
    $post = fn (int $amount) => $this->actingAs($pro, 'sanctum')->postJson('/api/v1/pro/withdrawals', ['amount_minor' => $amount], ['Idempotency-Key' => idempotencyKey()]);

    $post(15000000)->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'payout-account-missing'));
    savePayout($this, $pro);
    $post(15000000)->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'payout-account-cooling-off'));
    $this->travel(25)->hours();
    $post(9999999)->assertStatus(422); // below Rp100.000
    $post(22500001)->assertStatus(422); // more than available
    $post(15000000)->assertCreated();
    $post(10000000)->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'withdrawal-limit'));
});

it('refuses withdrawals to anyone who is not a professional', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->postJson('/api/v1/pro/withdrawals', ['amount_minor' => 10000000], ['Idempotency-Key' => idempotencyKey()])->assertNotFound();
});

it('lets finance approve and a second person confirm the transfer (#13)', function () {
    $s = availableEarnings($this);
    savePayout($this, $s['pro']['user']);
    $this->travel(25)->hours();
    $this->actingAs($s['pro']['user'], 'sanctum')->postJson('/api/v1/pro/withdrawals', ['amount_minor' => 22500000], ['Idempotency-Key' => idempotencyKey()])->assertCreated();
    $w = WithdrawalRequest::query()->sole();
    $approver = User::factory()->create()->assignRole('finance_admin');
    $payer = User::factory()->create()->assignRole('finance_admin');
    $service = app(Withdrawals::class);

    expect(fn () => $service->complete($w, $payer->id, 'BCA-1'))->toThrow(DomainProblem::class); // not approved yet
    $service->approve($w, $approver->id);
    expect(fn () => $service->complete($w->refresh(), $approver->id, 'BCA-1'))->toThrow(DomainProblem::class); // four-eyes
    $service->complete($w->refresh(), $payer->id, 'BCA-20270310-01');

    expect($w->refresh())->status->value->toBe('completed')->bank_reference->toBe('BCA-20270310-01')
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalReserved, 'IDR', $s['pro']['profile']->id))->toBe(0)
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalAvailable, 'IDR', $s['pro']['profile']->id))->toBe(0);
    $this->artisan('payments:reconcile')->assertSuccessful();
});

it('returns the money to the available balance when finance rejects a withdrawal (#13)', function () {
    $s = availableEarnings($this);
    savePayout($this, $s['pro']['user']);
    $this->travel(25)->hours();
    $this->actingAs($s['pro']['user'], 'sanctum')->postJson('/api/v1/pro/withdrawals', ['amount_minor' => 20000000], ['Idempotency-Key' => idempotencyKey()])->assertCreated();

    app(Withdrawals::class)->reject(WithdrawalRequest::query()->sole(), User::factory()->create()->assignRole('finance_admin')->id, 'Nama rekening tidak cocok');

    expect(app(Ledger::class)->balance(AccountCode::ProfessionalAvailable, 'IDR', $s['pro']['profile']->id))->toBe(22500000)
        ->and(app(Ledger::class)->balance(AccountCode::ProfessionalReserved, 'IDR', $s['pro']['profile']->id))->toBe(0);
});

it('keeps an audit trail and status history for every money movement (#14)', function () {
    $s = availableEarnings($this);
    savePayout($this, $s['pro']['user']);
    $this->travel(25)->hours();
    $this->actingAs($s['pro']['user'], 'sanctum')->postJson('/api/v1/pro/withdrawals', ['amount_minor' => 20000000], ['Idempotency-Key' => idempotencyKey()])->assertCreated();
    $w = WithdrawalRequest::query()->sole();
    app(Withdrawals::class)->approve($w, User::factory()->create()->assignRole('finance_admin')->id);
    app(Withdrawals::class)->complete($w->refresh(), User::factory()->create()->assignRole('finance_admin')->id, 'BCA-77');

    $actions = AuditLog::query()->pluck('action')->all();
    foreach (['payment.captured', 'order.paid', 'order.service_completed', 'order.earnings_released', 'payout_account.changed', 'withdrawal.requested', 'withdrawal.approved', 'withdrawal.completed'] as $expected) {
        expect($actions)->toContain($expected);
    }
    expect(StatusChange::query()->where('subject_type', 'withdrawal')->orderBy('id')->pluck('to_status')->all())->toBe(['requested', 'approved', 'completed'])
        ->and(AuditLog::query()->where('action', 'payout_account.changed')->value('context'))->not->toHaveKey('account_number');
    // Every journal balances and every operation matches the ledger.
    $this->artisan('payments:reconcile')->assertSuccessful();
});

it('reconciles with zero differences after a full day of activity', function () {
    // A paid session the client cancels early (refunded through the gateway)…
    $b = paidAppointment($this);
    $this->actingAs($b['client'], 'sanctum')->postJson('/api/v1/appointments/'.$b['appointment'].'/cancel', [], ['Idempotency-Key' => idempotencyKey()])->assertOk();
    $this->artisan('outbox:relay')->assertSuccessful();
    // …and a delivered one whose earnings were released.
    availableEarnings($this);
    app(Settlements::class)->record('SET-1', 'IDR', 50000000, 450000, CarbonImmutable::now(), User::factory()->create()->assignRole('finance_admin')->id);

    $this->artisan('payments:reconcile')->assertSuccessful()->expectsOutput('No differences.');
});

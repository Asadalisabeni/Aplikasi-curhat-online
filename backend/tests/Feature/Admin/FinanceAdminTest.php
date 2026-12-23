<?php

use App\Filament\Admin\Resources\CommissionRules\Pages\ManageCommissionRules;
use App\Filament\Admin\Resources\LedgerAccounts\Pages\ManageLedgerAccounts;
use App\Filament\Admin\Resources\Orders\Pages\ListOrders;
use App\Filament\Admin\Resources\Orders\Pages\ViewOrder;
use App\Filament\Admin\Resources\Withdrawals\Pages\ListWithdrawals;
use App\Filament\Admin\Resources\Withdrawals\Pages\ViewWithdrawal;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Payment\Application\Earnings;
use App\Modules\Payment\Models\CommissionRule;
use App\Modules\Payment\Models\Refund;
use App\Modules\Payment\Models\WithdrawalRequest;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

it('shows payments to finance only', function (string $role, bool $allowed) {
    $s = paidAppointment($this);
    $this->actingAs(User::factory()->create()->assignRole($role), 'web');

    $page = Livewire::test(ListOrders::class);
    $allowed ? $page->assertOk()->assertCanSeeTableRecords([$s['order']]) : $page->assertForbidden();
})->with([['finance_admin', true], ['super_admin', false], ['admin', false], ['customer_support', false], ['clinical_safety_officer', false]]);

it('lets finance refund a payment from the admin panel', function () {
    $s = paidAppointment($this);
    $this->actingAs(User::factory()->create()->assignRole('finance_admin'), 'web');

    Livewire::test(ViewOrder::class, ['record' => $s['order']->id])
        ->callAction('refund', ['amount_rupiah' => 100000, 'reason' => 'Gangguan teknis saat sesi'])
        ->assertHasNoFormErrors();

    expect(Refund::query()->sole())->amount_minor->toBe(10000000)->case->value->toBe('manual');
});

it('runs the withdrawal queue with four-eyes and audits opening a request', function () {
    $s = paidAppointment($this);
    $this->travelTo(marketplaceNow()->addHours(27));
    completeSession($s);
    $this->travel(4)->days();
    app(Earnings::class)->releaseDue();
    $this->actingAs($s['pro']['user'], 'sanctum')->putJson('/api/v1/pro/payout-account', ['bank_code' => 'BCA', 'account_number' => '1234567890', 'account_holder_name' => 'Dr. Contoh'])->assertOk();
    $this->travel(25)->hours();
    $this->postJson('/api/v1/pro/withdrawals', ['amount_minor' => 20000000], ['Idempotency-Key' => idempotencyKey()])->assertCreated();
    $w = WithdrawalRequest::query()->sole();
    $approver = User::factory()->create()->assignRole('finance_admin');
    $payer = User::factory()->create()->assignRole('finance_admin');

    $this->actingAs($approver, 'web');
    Livewire::test(ListWithdrawals::class)->assertOk()->assertCanSeeTableRecords([$w])->assertDontSee('1234567890');
    Livewire::test(ViewWithdrawal::class, ['record' => $w->id])->assertSee('1234567890')
        ->callAction('approve');
    // The approver cannot also confirm the transfer (four-eyes).
    Livewire::test(ViewWithdrawal::class, ['record' => $w->id])->assertActionHidden('approve')->assertActionHidden('complete');

    $this->actingAs($payer, 'web');
    Livewire::test(ViewWithdrawal::class, ['record' => $w->id])->callAction('complete', ['bank_reference' => 'BCA-55'])->assertHasNoFormErrors();

    expect($w->refresh()->status->value)->toBe('completed')
        ->and(AuditLog::query()->where('action', 'withdrawal.viewed')->count())->toBe(3);
});

it('keeps commission changes behind a second approver', function () {
    $finance = User::factory()->create()->assignRole('finance_admin');
    $this->actingAs($finance, 'web');
    Livewire::test(ManageCommissionRules::class)
        ->callAction('propose', ['country_code' => 'ID', 'commission_bps' => 1200, 'effective_from' => now()->addMonth()->toDateTimeString(), 'reason' => 'Usulan penyesuaian komisi'])
        ->assertHasNoFormErrors();
    $rule = CommissionRule::query()->where('status', 'proposed')->sole();

    Livewire::test(ManageCommissionRules::class)->assertTableActionHidden('approve', $rule);
    $this->actingAs(User::factory()->create()->assignRole('super_admin'), 'web');
    Livewire::test(ManageCommissionRules::class)->callTableAction('approve', $rule);

    expect($rule->refresh()->status->value)->toBe('approved');
});

it('shows the ledger read-only to finance', function () {
    paidAppointment($this);
    $this->actingAs(User::factory()->create()->assignRole('finance_admin'), 'web');
    Livewire::test(ManageLedgerAccounts::class)->assertOk()->assertSee('Rp250.000')->assertActionDoesNotExist('create');

    $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
    Livewire::test(ManageLedgerAccounts::class)->assertForbidden();
});

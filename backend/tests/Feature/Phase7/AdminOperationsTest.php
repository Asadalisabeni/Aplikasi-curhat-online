<?php

use App\Filament\Admin\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Admin\Resources\FeatureFlags\Pages\ManageFeatureFlags;
use App\Filament\Admin\Resources\Orders\Pages\ListOrders;
use App\Filament\Admin\Resources\SystemSettings\Pages\ManageSystemSettings;
use App\Filament\Admin\Support\CsvExport;
use App\Filament\Admin\Widgets\FinanceStats;
use App\Filament\Admin\Widgets\OperationsStats;
use App\Filament\Admin\Widgets\SafetyStats;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Settings\Contracts\FeatureFlags;
use App\Modules\Settings\Contracts\Settings;
use App\Modules\Settings\Domain\ChangeRule;
use App\Modules\Settings\Models\FeatureFlag;
use App\Modules\Settings\Models\SystemSetting;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

describe('CSV export', function () {
    it('neutralises spreadsheet formulas and quotes text', function () {
        expect(CsvExport::line(['=HYPERLINK("x")', '+1', '@SUM', 'biasa', 'a"b', -500, null, true]))
            ->toBe('"\'=HYPERLINK(""x"")","\'+1","\'@SUM","biasa","a""b",-500,,true');
    });

    it('exports payments for finance without client identity, and audits it', function () {
        $this->travelTo(marketplaceNow());
        $s = paidAppointment($this);
        $this->actingAs(User::factory()->create()->assignRole('finance_admin'), 'web');

        $res = Livewire::test(ListOrders::class)->callAction('export', ['from' => '2027-02-01', 'until' => '2027-03-01']);
        $res->assertFileDownloaded();
        $csv = base64_decode($res->effects['download']['content']);

        expect($csv)->toContain($s['order']->reference)->toContain('25000000')->not->toContain($s['client']->id)->not->toContain($s['client']->email)
            ->and(AuditLog::query()->where('action', 'export.generated')->sole())->subject_id->toBe('payments')->context->toMatchArray(['rows' => 1]);
    });

    it('lets support export bookings but not payments', function () {
        $this->actingAs(User::factory()->create()->assignRole('customer_support'), 'web');
        Livewire::test(ListAppointments::class)->assertActionVisible('export');
        Livewire::test(ListOrders::class)->assertForbidden();
    });
});

describe('settings and feature flags', function () {
    it('classifies keys by who may change them', function () {
        expect(ChangeRule::for('safety.procedures_approved'))->toBe(ChangeRule::Locked)
            ->and(ChangeRule::for('refund.late_cancel_percent'))->toBe(ChangeRule::Restricted)
            ->and(ChangeRule::for('professional_category.psychiatrist'))->toBe(ChangeRule::Restricted)
            ->and(ChangeRule::for('consultation.join_early_minutes'))->toBe(ChangeRule::Operational);
    });

    it('lets an admin change ordinary settings with an audited reason', function () {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin, 'web');
        $row = SystemSetting::query()->where('key', 'consultation.join_early_minutes')->whereNull('country_code')->firstOrFail();

        Livewire::test(ManageSystemSettings::class)->callTableAction('change', $row, ['value' => '12', 'reason' => 'Uji coba jendela masuk lebih lama'])->assertHasNoTableActionErrors();

        expect(app(Settings::class)->get('consultation.join_early_minutes'))->toBe(12)
            ->and(AuditLog::query()->where('action', 'settings.changed')->where('actor_id', $admin->id)->exists())->toBeTrue()
            ->and(AuditLog::query()->where('action', 'settings.change_reason')->value('context'))->toMatchArray(['reason' => 'Uji coba jendela masuk lebih lama']);
    });

    it('refuses a value of a different type', function () {
        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
        $row = SystemSetting::query()->where('key', 'consultation.join_early_minutes')->whereNull('country_code')->firstOrFail();
        Livewire::test(ManageSystemSettings::class)->callTableAction('change', $row, ['value' => '"sepuluh"', 'reason' => 'Nilai salah tipe untuk uji'])->assertHasTableActionErrors(['value']);
        expect(app(Settings::class)->get('consultation.join_early_minutes'))->toBe(10);
    });

    it('keeps money and legal settings for super admins, and safety flags for nobody', function () {
        $refund = SystemSetting::query()->where('key', 'refund.late_cancel_percent')->firstOrFail();
        $safety = FeatureFlag::query()->where('key', 'safety.procedures_approved')->firstOrFail();
        $psychiatrist = FeatureFlag::query()->where('key', 'professional_category.psychiatrist')->firstOrFail();

        $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
        Livewire::test(ManageSystemSettings::class)->assertTableActionHidden('change', $refund);
        Livewire::test(ManageFeatureFlags::class)->assertTableActionHidden('toggle', $safety)->assertTableActionHidden('toggle', $psychiatrist);

        $this->actingAs(User::factory()->create()->assignRole('super_admin'), 'web');
        Livewire::test(ManageSystemSettings::class)->assertTableActionVisible('change', $refund);
        Livewire::test(ManageFeatureFlags::class)->assertTableActionHidden('toggle', $safety)->assertTableActionVisible('toggle', $psychiatrist);
        expect(app(FeatureFlags::class)->enabled('safety.procedures_approved'))->toBeFalse();
    });
});

describe('dashboard', function () {
    it('shows each role only its own figures', function () {
        $this->actingAs(User::factory()->create()->assignRole('customer_support'), 'web');
        expect(OperationsStats::canView())->toBeTrue()->and(FinanceStats::canView())->toBeFalse()->and(SafetyStats::canView())->toBeFalse();

        $this->actingAs(User::factory()->create()->assignRole('finance_admin'), 'web');
        expect(FinanceStats::canView())->toBeTrue()->and(OperationsStats::canView())->toBeFalse();
        Livewire::test(FinanceStats::class)->assertOk()->assertSee('Pencairan menunggu');

        $this->actingAs(User::factory()->create()->assignRole('clinical_safety_officer'), 'web');
        Livewire::test(SafetyStats::class)->assertOk()->assertSee('Insiden terbuka')->assertDontSee('Break-glass menunggu');
    });
});

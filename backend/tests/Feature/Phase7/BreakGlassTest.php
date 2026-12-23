<?php

// Break-glass (security-architecture §4, DL-006) and critical test #15.

use App\Filament\Admin\Resources\BreakGlassGrants\Pages\ListBreakGlassGrants;
use App\Filament\Admin\Resources\BreakGlassGrants\Pages\OpenBreakGlassSession;
use App\Filament\Admin\Resources\BreakGlassGrants\Pages\ViewBreakGlassGrant;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Clinical\Application\BreakGlassRecords;
use App\Modules\Consultation\Application\BreakGlassTranscript;
use App\Modules\Identity\Models\User;
use App\Modules\Safety\Application\BreakGlassAccess;
use App\Modules\Safety\Domain\BreakGlassCategory;
use App\Modules\Safety\Models\BreakGlassGrant;
use App\Shared\Exceptions\DomainProblem;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Storage::fake('local');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->s = sessionWithClinicalData($this);
    $this->officer = User::factory()->create()->assignRole('clinical_safety_officer');
    $this->approver = User::factory()->create()->assignRole('super_admin');
    $this->access = app(BreakGlassAccess::class);
});

function bgRequest($test): BreakGlassGrant
{
    return $test->access->request($test->officer->id, $test->s['session'], BreakGlassCategory::SafetyRisk, 'Laporan risiko bunuh diri dari klien, perlu konteks percakapan.');
}

it('gives no access before approval, then read-only access to the requester only', function () {
    $grant = bgRequest($this);
    expect(fn () => app(BreakGlassTranscript::class)->messages($this->s['session'], $this->officer->id))->toThrow(DomainProblem::class);

    $this->access->approve($grant, $this->approver->id, 'Disetujui');

    expect(app(BreakGlassTranscript::class)->messages($this->s['session'], $this->officer->id)->pluck('body')->all())->toBe(['Pesan rahasia klien', 'Balasan profesional'])
        ->and(app(BreakGlassRecords::class)->forSession($this->s['session'], $this->officer->id)['notes']->first()->body)->toBe('Catatan klinis rahasia')
        // The approver and anyone else still have no access.
        ->and(fn () => app(BreakGlassTranscript::class)->messages($this->s['session'], $this->approver->id))->toThrow(DomainProblem::class)
        ->and(fn () => app(BreakGlassRecords::class)->forSession($this->s['session'], User::factory()->create()->assignRole('clinical_safety_officer')->id))->toThrow(DomainProblem::class);

    expect(AuditLog::query()->where('action', 'break_glass.accessed')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'break_glass.accessed')->pluck('context')->flatten()->all())->not->toContain('Pesan rahasia klien');
});

it('requires a different person with approval rights (four-eyes, no self-approval)', function () {
    $grant = bgRequest($this);
    $otherOfficer = User::factory()->create()->assignRole('clinical_safety_officer');
    $bothRoles = $this->officer->assignRole('super_admin');

    expect(fn () => $this->access->approve($grant, $bothRoles->id))->toThrow(DomainProblem::class)       // self
        ->and(fn () => $this->access->approve($grant, $otherOfficer->id))->toThrow(DomainProblem::class) // no approve right
        ->and(fn () => $this->access->approve($grant, User::factory()->create()->assignRole('admin')->id))->toThrow(DomainProblem::class);
    expect($grant->refresh()->status->value)->toBe('requested');
});

it('only lets clinical safety officers request access', function (string $role) {
    expect(fn () => $this->access->request(User::factory()->create()->assignRole($role)->id, $this->s['session'], BreakGlassCategory::SafetyRisk, 'Alasan yang cukup panjang untuk lolos validasi.'))
        ->toThrow(DomainProblem::class);
})->with(['admin', 'super_admin', 'customer_support', 'moderator', 'finance_admin', 'verification_officer']);

it('expires after the configured time and can be revoked early', function () {
    $grant = $this->access->approve(bgRequest($this), $this->approver->id);
    expect($grant->expires_at->diffInMinutes(now()))->toEqual(-60.0);

    $this->travel(61)->minutes();
    expect(fn () => app(BreakGlassTranscript::class)->messages($this->s['session'], $this->officer->id))->toThrow(DomainProblem::class);

    $second = $this->access->approve(bgRequest($this), $this->approver->id);
    $this->access->revoke($second, $this->officer->id);
    expect(fn () => app(BreakGlassTranscript::class)->messages($this->s['session'], $this->officer->id))->toThrow(DomainProblem::class);
});

it('stops access at once when the officer loses the role', function () {
    $this->access->approve(bgRequest($this), $this->approver->id);
    $this->officer->removeRole('clinical_safety_officer');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(fn () => app(BreakGlassTranscript::class)->messages($this->s['session'], $this->officer->id))->toThrow(DomainProblem::class);
});

it('refuses a short reason and a second open request for the same session', function () {
    expect(fn () => $this->access->request($this->officer->id, $this->s['session'], BreakGlassCategory::SafetyRisk, 'pendek'))->toThrow(DomainProblem::class);
    bgRequest($this);
    expect(fn () => bgRequest($this))->toThrow(DomainProblem::class);
});

describe('admin panel', function () {
    it('runs the request, approval and read-only view in the panel', function () {
        $this->actingAs($this->officer, 'web');
        Livewire::test(ListBreakGlassGrants::class)
            ->callAction('request', ['session_id' => $this->s['session'], 'category' => 'safety_risk', 'reason' => 'Klien melaporkan ancaman serius, perlu dibaca.'])
            ->assertHasNoActionErrors();
        $grant = BreakGlassGrant::query()->sole();
        Livewire::test(ViewBreakGlassGrant::class, ['record' => $grant->id])->assertActionHidden('approve')->assertActionHidden('open');

        $this->actingAs($this->approver, 'web');
        Livewire::test(ViewBreakGlassGrant::class, ['record' => $grant->id])->callAction('approve', ['note' => 'ok'])->assertHasNoActionErrors();
        // The approver cannot open the content.
        Livewire::test(OpenBreakGlassSession::class, ['record' => $grant->id])->assertNotFound();

        $this->actingAs($this->officer, 'web');
        Livewire::test(OpenBreakGlassSession::class, ['record' => $grant->id])->assertOk()
            ->assertSee('Pesan rahasia klien')->assertSee('Catatan klinis rahasia')->assertSee('Ringkasan sesi');
        expect(AuditLog::query()->where('action', 'break_glass.accessed')->count())->toBe(2);
    });

    it('keeps general staff out of break-glass entirely', function (string $role) {
        $this->actingAs(User::factory()->create()->assignRole($role), 'web');
        Livewire::test(ListBreakGlassGrants::class)->assertForbidden();
    })->with(['admin', 'customer_support', 'moderator', 'finance_admin', 'verification_officer']);

    it('shows officers only their own requests', function () {
        bgRequest($this);
        $this->actingAs(User::factory()->create()->assignRole('clinical_safety_officer'), 'web');
        Livewire::test(ListBreakGlassGrants::class)->assertOk()->assertCountTableRecords(0);
        $this->actingAs($this->approver, 'web');
        Livewire::test(ListBreakGlassGrants::class)->assertCountTableRecords(1);
    });
});

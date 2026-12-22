<?php

use App\Filament\Admin\Resources\Professionals\Pages\ListProfessionals;
use App\Filament\Admin\Resources\Professionals\Pages\ViewProfessional;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Professional\Application\ProfessionalVerifier;
use App\Modules\Professional\Models\ProfessionalVerification;
use App\Shared\Exceptions\DomainProblem;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    ['user' => $this->pro, 'profile' => $this->profile] = submittedProfessional($this);
    $this->officer = User::factory()->create()->assignRole('verification_officer');
});

it('shows the verification queue only to verification officers', function () {
    $this->actingAs($this->officer, 'web');
    Livewire::test(ListProfessionals::class)->assertOk()->assertCanSeeTableRecords([$this->profile]);

    $this->actingAs(User::factory()->create()->assignRole('admin'), 'web');
    Livewire::test(ListProfessionals::class)->assertForbidden();
});

it('approves after the officer confirms a valid licence', function () {
    $credential = $this->profile->credentials()->firstOrFail();
    $this->actingAs($this->officer, 'web');

    Livewire::test(ViewProfessional::class, ['record' => $this->profile->getKey()])
        ->callAction('approve', ['valid_credentials' => [$credential->id], 'note' => 'Dicek di registri HIMPSI'])
        ->assertHasNoFormErrors();

    $this->profile->refresh();
    expect($this->profile->verification_status->value)->toBe('verified')
        ->and($this->profile->accepting_bookings)->toBeFalse()
        ->and($credential->refresh()->status->value)->toBe('valid')
        ->and(AuditLog::query()->where('action', 'professional.verified')->value('actor_id'))->toBe($this->officer->id);
});

it('refuses approval without a confirmed licence', function () {
    expect(fn () => app(ProfessionalVerifier::class)->approve($this->profile, $this->officer->id, []))
        ->toThrow(DomainProblem::class);
});

it('rejects with a reason that the applicant can read, and lets them resubmit', function () {
    $this->actingAs($this->officer, 'web');
    Livewire::test(ViewProfessional::class, ['record' => $this->profile->getKey()])
        ->callAction('reject', ['reason' => 'Nama pada SIPP tidak sesuai dengan nama akun.'])
        ->assertHasNoFormErrors();

    $this->actingAs($this->pro, 'sanctum')->getJson('/api/v1/pro/application')
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Nama pada SIPP tidak sesuai dengan nama akun.');
    $this->patchJson('/api/v1/pro/application', ['public_name' => 'Rina Pratama'])->assertOk();
    $this->postJson('/api/v1/pro/application/submit')->assertOk()->assertJsonPath('data.status', 'submitted');
});

it('does not let anyone review their own application', function () {
    $this->pro->assignRole('verification_officer');

    expect($this->pro->can('review', $this->profile))->toBeFalse()
        ->and(fn () => app(ProfessionalVerifier::class)->reject($this->profile, $this->pro->id, 'Tidak boleh meninjau diri sendiri'))
        ->toThrow(DomainProblem::class);
});

it('audits every credential document download and serves the decrypted file', function () {
    $credential = $this->profile->credentials()->firstOrFail();
    $this->actingAs($this->officer, 'web');

    Livewire::test(ViewProfessional::class, ['record' => $this->profile->getKey()])
        ->callAction('downloadCredential', ['credential' => $credential->id])
        ->assertFileDownloaded('credential-'.$credential->id.'.pdf', '%PDF-1.4 SECRET-LICENCE-CONTENT');

    expect(AuditLog::query()->where('action', 'professional.credential_downloaded')->exists())->toBeTrue();
});

it('keeps the decision history append-only', function () {
    $entry = ProfessionalVerification::query()->firstOrFail();

    expect(fn () => $entry->update(['reason' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('suspension closes bookings immediately', function () {
    $verifier = app(ProfessionalVerifier::class);
    $verifier->approve($this->profile, $this->officer->id, $this->profile->credentials()->pluck('id')->all());
    $this->profile->refresh()->forceFill(['accepting_bookings' => true])->save();

    $verifier->suspend($this->profile, $this->officer->id, 'Laporan pelanggaran etik sedang diselidiki');

    expect($this->profile->refresh()->verification_status->value)->toBe('suspended')
        ->and($this->profile->accepting_bookings)->toBeFalse();
});

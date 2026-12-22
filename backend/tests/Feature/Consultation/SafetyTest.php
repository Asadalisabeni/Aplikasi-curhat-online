<?php

// Critical business test #16 (mechanisms only). The crisis procedure itself is not approved yet (D-08):
// `safety.procedures_approved` stays off and #16 cannot be declared passed until a Clinical Lead signs off.

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Safety\Application\SafetyReports;
use App\Modules\Safety\Domain\IncidentStatus;
use App\Modules\Safety\Models\EmergencyResource;
use App\Modules\Safety\Models\SafetyIncident;
use App\Modules\Settings\Models\FeatureFlag;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Obviously fake contact for tests; real numbers are entered and verified by people, never seeded. */
function fakeResource(array $attributes = []): EmergencyResource
{
    return EmergencyResource::query()->create(array_merge([
        'country_code' => 'ID', 'name' => 'Layanan Uji', 'phone' => '000-TEST', 'languages' => ['id'],
        'active' => true, 'verified_at' => now(), 'review_due_on' => now()->addMonths(6)->toDateString(),
    ], $attributes));
}

it('ships no emergency numbers and reports the procedures as not approved', function () {
    expect(EmergencyResource::query()->count())->toBe(0);

    $this->getJson('/api/v1/safety/resources?country=ID')->assertOk()
        ->assertJsonPath('data.procedures_approved', false)
        ->assertJsonPath('data.resources', []);
});

it('serves only active, verified, unexpired contacts without login', function () {
    fakeResource(['name' => 'Terverifikasi']);
    fakeResource(['name' => 'Nonaktif', 'active' => false]);
    fakeResource(['name' => 'Belum diverifikasi', 'verified_at' => null, 'review_due_on' => null]);
    fakeResource(['name' => 'Kedaluwarsa', 'review_due_on' => now()->subDay()->toDateString()]);
    fakeResource(['name' => 'Negara lain', 'country_code' => 'MY']);

    $this->getJson('/api/v1/safety/resources?country=id')->assertOk()
        ->assertJsonCount(1, 'data.resources')
        ->assertJsonPath('data.resources.0.name', 'Terverifikasi');
});

it('voids the verification when a contact number changes', function () {
    $r = fakeResource();
    $r->update(['phone' => '000-TEST-2']);

    expect($r->refresh()->verified_at)->toBeNull();
    $this->getJson('/api/v1/safety/resources?country=ID')->assertJsonPath('data.resources', []);
});

it('reflects the approval flag once a Clinical Lead has approved the procedures', function () {
    FeatureFlag::query()->where('key', 'safety.procedures_approved')->update(['enabled' => true]);
    cache()->flush();

    $this->getJson('/api/v1/safety/resources?country=ID')->assertJsonPath('data.procedures_approved', true);
});

describe('incidents', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->travelTo(marketplaceNow());
        ['pro' => $this->pro, 'client' => $this->client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
        $this->travelTo('2027-03-02T02:00:00Z');
        $this->session = $this->actingAs($this->client, 'sanctum')->postJson(consultationUrl($a, '/join'))->json('data.session_id');
    });

    it('lets the professional raise an incident, stored encrypted and audited without content (SAF-04)', function () {
        $this->actingAs($this->pro['user'], 'sanctum')->postJson('/api/v1/sessions/'.$this->session.'/incidents', [
            'kind' => 'risk_to_self', 'severity' => 'critical',
            'description' => 'Klien menyebut rencana menyakiti diri', 'actions_taken' => 'Memberikan kontak darurat',
        ])->assertCreated()->assertJsonPath('data.status', 'open');

        $incident = SafetyIncident::query()->sole();
        expect($incident->description)->toBe('Klien menyebut rencana menyakiti diri')
            ->and((string) DB::table('safety_incidents')->value('description'))->not->toContain('menyakiti')
            ->and(AuditLog::query()->get()->toJson())->not->toContain('menyakiti')
            ->and(AuditLog::query()->where('action', 'safety_incident.raised')->value('context'))->toMatchArray(['severity' => 'critical']);
    });

    it('lets the client report the professional, with immediate danger marked critical (SAF-05)', function () {
        $this->actingAs($this->client, 'sanctum')->postJson('/api/v1/sessions/'.$this->session.'/reports', [
            'description' => 'Profesional berkata kasar', 'immediate_danger' => true,
        ])->assertCreated();

        expect(SafetyIncident::query()->sole())
            ->reporter_role->toBe('client')
            ->severity->value->toBe('critical')
            ->kind->value->toBe('abuse_by_professional');
    });

    it('accepts incidents and reports only from the session participants', function () {
        $outsider = User::factory()->create();
        $this->actingAs($outsider, 'sanctum');
        $this->postJson('/api/v1/sessions/'.$this->session.'/reports', ['description' => 'x'])->assertNotFound();
        $this->postJson('/api/v1/sessions/'.$this->session.'/incidents', ['kind' => 'other', 'severity' => 'low', 'description' => 'x'])->assertNotFound();
        $this->actingAs($this->client, 'sanctum')
            ->postJson('/api/v1/sessions/'.$this->session.'/incidents', ['kind' => 'other', 'severity' => 'low', 'description' => 'x'])->assertNotFound();
        $this->actingAs($this->pro['user'], 'sanctum')
            ->postJson('/api/v1/sessions/'.$this->session.'/reports', ['description' => 'x'])->assertNotFound();

        expect(SafetyIncident::query()->count())->toBe(0);
    });

    it('lets a safety officer review, but not their own report', function () {
        $this->actingAs($this->pro['user'], 'sanctum')->postJson('/api/v1/sessions/'.$this->session.'/incidents', [
            'kind' => 'abuse_by_client', 'severity' => 'medium', 'description' => 'Kata-kata kasar',
        ])->assertCreated();
        $incident = SafetyIncident::query()->sole();
        $officer = User::factory()->create()->assignRole('clinical_safety_officer');

        expect($officer->can('review', $incident))->toBeTrue()
            ->and(User::factory()->create()->assignRole('admin')->can('view', $incident))->toBeFalse();

        app(SafetyReports::class)->review($incident, $officer->id, IncidentStatus::Closed);
        expect($incident->refresh()->status)->toBe(IncidentStatus::Closed)
            ->and(fn () => app(SafetyReports::class)->review($incident, $this->pro['user']->id, IncidentStatus::Open))->toThrow(DomainProblem::class)
            ->and(fn () => $incident->delete())->toThrow(LogicException::class);
    });
});

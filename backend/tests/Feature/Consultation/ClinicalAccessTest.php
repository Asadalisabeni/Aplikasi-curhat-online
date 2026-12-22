<?php

// Critical business test #15: nobody can reach clinical data without the right to it.

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Identity\Models\User;
use App\Modules\Safety\Models\SafetyIncident;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
    ['pro' => $this->pro, 'client' => $this->client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $this->session = $this->actingAs($this->client, 'sanctum')->postJson(consultationUrl($a, '/join'))->json('data.session_id');
    $this->note = '/api/v1/pro/sessions/'.$this->session.'/note';
    $this->summary = '/api/v1/pro/sessions/'.$this->session.'/summary';
});

it('keeps clinical notes private to their author, as append-only versions (#15)', function () {
    $this->actingAs($this->pro['user'], 'sanctum');
    $this->getJson($this->note)->assertOk()->assertJsonPath('data', null);
    $this->putJson($this->note, ['body' => 'Keluhan: gangguan tidur dua minggu.'])->assertOk()->assertJsonPath('data.version', 1);
    $this->putJson($this->note, ['body' => 'Keluhan: gangguan tidur dua minggu. Rencana: sesi lanjutan.'])->assertOk()->assertJsonPath('data.version', 2);
    $this->getJson($this->note)->assertOk()->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.body', 'Keluhan: gangguan tidur dua minggu. Rencana: sesi lanjutan.');

    expect(ClinicalNote::query()->count())->toBe(2)
        ->and((string) DB::table('clinical_notes')->value('body'))->not->toContain('tidur')
        ->and(AuditLog::query()->get()->toJson())->not->toContain('tidur')
        ->and(AuditLog::query()->where('action', 'clinical_note.viewed')->count())->toBe(1) // the empty first read reveals nothing
        ->and(fn () => ClinicalNote::query()->first()->update(['body' => 'x']))->toThrow(LogicException::class);
});

it('refuses clinical notes to the client, other professionals and every staff role (#15)', function (string $who) {
    $this->actingAs($this->pro['user'], 'sanctum')->putJson($this->note, ['body' => 'rahasia klinis'])->assertOk();

    $actor = match ($who) {
        'client' => $this->client,
        'other_professional' => bookableProfessional($this, ['public_name' => 'Profesional Lain'])['user'],
        default => User::factory()->create()->assignRole($who),
    };
    $this->actingAs($actor, 'sanctum');
    $this->getJson($this->note)->assertNotFound();
    $this->putJson($this->note, ['body' => 'menimpa'])->assertNotFound();
    $this->getJson($this->summary)->assertNotFound();
    $this->putJson($this->summary, ['body' => 'x'])->assertNotFound();
    $this->postJson($this->summary.'/share')->assertNotFound();

    expect(ClinicalNote::query()->count())->toBe(1);
})->with(['client', 'other_professional', 'admin', 'super_admin', 'customer_support', 'moderator', 'finance_admin', 'verification_officer', 'clinical_safety_officer']);

it('shows the summary to the client only after the professional shares it, then freezes it', function () {
    $clientView = '/api/v1/sessions/'.$this->session.'/summary';

    $this->actingAs($this->pro['user'], 'sanctum')->putJson($this->summary, ['body' => 'Latihan napas 4-7-8 tiap malam.'])->assertOk()
        ->assertJsonPath('data.shared_at', null);
    $this->actingAs($this->client, 'sanctum')->getJson($clientView)->assertNotFound();

    $this->actingAs($this->pro['user'], 'sanctum')->postJson($this->summary.'/share')->assertOk();
    $this->putJson($this->summary, ['body' => 'diubah'])->assertStatus(409);

    $this->actingAs($this->client, 'sanctum')->getJson($clientView)->assertOk()
        ->assertJsonPath('data.body', 'Latihan napas 4-7-8 tiap malam.');
    $this->actingAs(User::factory()->create()->assignRole('admin'), 'sanctum')->getJson($clientView)->assertNotFound();

    expect(AuditLog::query()->where('action', 'consultation_summary.viewed')->count())->toBe(1);
});

it('gives general admins no admin-panel access to safety incidents', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $super = User::factory()->create()->assignRole('super_admin');
    $officer = User::factory()->create()->assignRole('clinical_safety_officer');

    expect($admin->can('viewAny', SafetyIncident::class))->toBeFalse()
        ->and($super->can('viewAny', SafetyIncident::class))->toBeFalse()
        ->and($officer->can('viewAny', SafetyIncident::class))->toBeTrue();
});

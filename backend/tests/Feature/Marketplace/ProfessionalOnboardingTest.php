<?php

// Critical business test #2: professionals can register (apply) as a professional.

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Professional\Models\ProfessionalCredential;
use App\Modules\Professional\Models\ProfessionalProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

it('lets a user with a verified phone apply and grants the professional role', function () {
    $user = professionalUser();

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/pro/application', applicationPayload())
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.accepting_bookings', false)
        ->assertJsonPath('data.specializations', ['anxiety', 'depression']);

    expect($user->refresh()->hasRole('professional'))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'professional.applied')->exists())->toBeTrue();
});

it('requires a verified phone number', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')
        ->postJson('/api/v1/pro/application', applicationPayload())
        ->assertStatus(403)->assertJsonPath('type', config('app.url').'/problems/phone-verification-required');
});

it('keeps psychiatrist applications closed while the category flag is off (DL-001)', function () {
    $this->actingAs(professionalUser(), 'sanctum')
        ->postJson('/api/v1/pro/application', applicationPayload(['category' => 'psychiatrist']))
        ->assertStatus(422)->assertJsonPath('type', config('app.url').'/problems/category-unavailable');
});

it('allows only one application per account', function () {
    $this->actingAs(professionalUser(), 'sanctum');
    $this->postJson('/api/v1/pro/application', applicationPayload())->assertCreated();
    $this->postJson('/api/v1/pro/application', applicationPayload())->assertStatus(409);
});

it('validates the application', function () {
    $this->actingAs(professionalUser(), 'sanctum')
        ->postJson('/api/v1/pro/application', applicationPayload(['specializations' => ['made-up'], 'languages' => ['xx'], 'years_experience' => -1]))
        ->assertStatus(422)->assertJsonValidationErrors(['specializations.0', 'languages.0', 'years_experience'], 'errors');
});

it('encrypts the licence number and the uploaded document at rest', function () {
    $this->actingAs(professionalUser(), 'sanctum')->postJson('/api/v1/pro/application', applicationPayload())->assertCreated();

    licenceUpload($this)->assertCreated()->assertJsonPath('data.number', '••••••8821');

    $credential = ProfessionalCredential::query()->firstOrFail();
    $rawNumber = DB::table('professional_credentials')->value('number');
    $stored = Storage::disk('local')->get($credential->file_path);

    expect($rawNumber)->toStartWith('fe1:')->not->toContain('8821')
        ->and($stored)->not->toContain('SECRET-LICENCE-CONTENT')
        ->and($credential->number)->toBe('SIPP-0123-4567-8821');
});

it('requires an expiry date on practice licences and rejects unsupported files', function () {
    $this->actingAs(professionalUser(), 'sanctum')->postJson('/api/v1/pro/application', applicationPayload())->assertCreated();

    licenceUpload($this, ['expires_on' => null])->assertStatus(422)->assertJsonValidationErrors(['expires_on'], 'errors');
    licenceUpload($this, ['file' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')])
        ->assertStatus(422)->assertJsonValidationErrors(['file'], 'errors');
});

it('enforces price bounds and unique offerings', function () {
    $this->actingAs(professionalUser(), 'sanctum')->postJson('/api/v1/pro/application', applicationPayload())->assertCreated();

    $this->putJson('/api/v1/pro/offerings', ['offerings' => [['method' => 'video', 'duration_min' => 60, 'price_minor' => 100]]])
        ->assertStatus(422)->assertJsonValidationErrors(['offerings.0.price_minor'], 'errors');
    $this->putJson('/api/v1/pro/offerings', ['offerings' => [
        ['method' => 'video', 'duration_min' => 60, 'price_minor' => 20000000],
        ['method' => 'video', 'duration_min' => 60, 'price_minor' => 30000000],
    ]])->assertStatus(422);
    $this->putJson('/api/v1/pro/offerings', ['offerings' => [['method' => 'video', 'duration_min' => 50, 'price_minor' => 20000000]]])
        ->assertStatus(422)->assertJsonValidationErrors(['offerings.0.duration_min'], 'errors');
});

it('deactivates removed offerings instead of deleting them', function () {
    $this->actingAs(professionalUser(), 'sanctum')->postJson('/api/v1/pro/application', applicationPayload())->assertCreated();
    $this->putJson('/api/v1/pro/offerings', ['offerings' => [
        ['method' => 'video', 'duration_min' => 60, 'price_minor' => 20000000],
        ['method' => 'chat', 'duration_min' => 30, 'price_minor' => 10000000],
    ]])->assertOk();
    $this->putJson('/api/v1/pro/offerings', ['offerings' => [['method' => 'video', 'duration_min' => 60, 'price_minor' => 22000000]]])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.price_minor', 22000000);

    expect(DB::table('service_offerings')->count())->toBe(2)
        ->and(DB::table('service_offerings')->where('active', true)->count())->toBe(1);
});

it('refuses to submit an incomplete application and lists what is missing', function () {
    $this->actingAs(professionalUser(), 'sanctum')->postJson('/api/v1/pro/application', applicationPayload())->assertCreated();

    $this->postJson('/api/v1/pro/application/submit')
        ->assertStatus(422)->assertJsonPath('type', config('app.url').'/problems/application-incomplete')
        ->assertJsonStructure(['errors' => ['credentials', 'offerings']]);
});

it('submits a complete application and locks it for review', function () {
    ['profile' => $profile] = submittedProfessional($this);

    expect($profile->submitted_at)->not->toBeNull();
    $this->patchJson('/api/v1/pro/application', ['bio' => 'changed'])->assertStatus(409);
    licenceUpload($this)->assertStatus(409);
});

it('shows the professional their own application without exposing full credential numbers', function () {
    submittedProfessional($this);

    $this->getJson('/api/v1/pro/application')->assertOk()
        ->assertJsonPath('data.credentials.0.number', '••••••8821')
        ->assertJsonMissingPath('data.credentials.0.file_path');
});

it('returns 404 for professional endpoints when the user has not applied', function () {
    $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/pro/application')->assertNotFound();
});

it('cannot open bookings before being verified', function () {
    submittedProfessional($this);

    $this->patchJson('/api/v1/pro/status', ['accepting_bookings' => true])
        ->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/not-verified');
    expect(ProfessionalProfile::query()->value('accepting_bookings'))->toBeFalse();
});

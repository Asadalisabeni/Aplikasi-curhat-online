<?php

use App\Modules\Identity\Models\User;
use App\Modules\Professional\Application\ProfessionalVerifier;
use App\Modules\Professional\Models\ProfessionalProfile;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** Fixed clock for marketplace tests: Monday 1 March 2027, 00:00 UTC (07:00 WIB). */
function marketplaceNow(): CarbonImmutable
{
    return CarbonImmutable::parse('2027-03-01T00:00:00Z');
}

function professionalUser(array $attributes = []): User
{
    return User::factory()->create(array_merge(['phone_e164' => '+6281'.random_int(100000000, 999999999), 'phone_verified_at' => now()], $attributes));
}

function applicationPayload(array $overrides = []): array
{
    return array_merge([
        'category' => 'psychologist',
        'public_name' => 'Rina Pratama, M.Psi., Psikolog',
        'bio' => 'Psikolog klinis dewasa, fokus kecemasan dan depresi.',
        'years_experience' => 6,
        'languages' => ['id', 'en'],
        'specializations' => ['anxiety', 'depression'],
    ], $overrides);
}

function licenceUpload($test, array $overrides = [])
{
    return $test->post('/api/v1/pro/credentials', array_merge([
        'type' => 'practice_license',
        'number' => 'SIPP-0123-4567-8821',
        'issuer' => 'HIMPSI',
        'issued_on' => '2024-01-10',
        'expires_on' => '2029-01-10',
        'file' => UploadedFile::fake()->createWithContent('sipp.pdf', '%PDF-1.4 SECRET-LICENCE-CONTENT'),
    ], $overrides), ['Accept' => 'application/json']);
}

/**
 * Takes a professional through the real API up to submission.
 *
 * @return array{user: User, profile: ProfessionalProfile}
 */
function submittedProfessional($test, array $application = [], ?array $offerings = null): array
{
    $user = professionalUser();
    $test->actingAs($user, 'sanctum');
    $test->postJson('/api/v1/pro/application', applicationPayload($application))->assertCreated();
    licenceUpload($test)->assertCreated();
    $test->putJson('/api/v1/pro/offerings', ['offerings' => $offerings ?? [
        ['method' => 'video', 'duration_min' => 60, 'price_minor' => 25000000],
        ['method' => 'chat', 'duration_min' => 30, 'price_minor' => 10000000],
    ]])->assertOk();
    $test->postJson('/api/v1/pro/application/submit')->assertOk()->assertJsonPath('data.status', 'submitted');

    return ['user' => $user, 'profile' => ProfessionalProfile::query()->where('user_id', $user->id)->firstOrFail()];
}

/**
 * A verified professional, open for bookings, working 09:00–17:00 Asia/Jakarta every day.
 *
 * @return array{user: User, profile: ProfessionalProfile, offering: string}
 */
function bookableProfessional($test, array $application = [], ?array $offerings = null): array
{
    ['user' => $user, 'profile' => $profile] = submittedProfessional($test, $application, $offerings);

    $officer = User::factory()->create()->assignRole('verification_officer');
    app(ProfessionalVerifier::class)->approve($profile, $officer->id, $profile->credentials()->pluck('id')->all());

    $test->actingAs($user, 'sanctum');
    $test->putJson('/api/v1/pro/availability/rules', ['rules' => array_map(
        fn (int $d) => ['weekday' => $d, 'start' => '09:00', 'end' => '17:00'], range(1, 7),
    )])->assertOk();
    $test->patchJson('/api/v1/pro/status', ['accepting_bookings' => true])->assertOk();

    $profile->refresh();

    return [
        'user' => $user,
        'profile' => $profile,
        'offering' => $profile->offerings()->where('method', 'video')->value('id') ?? $profile->offerings()->value('id'),
    ];
}

function idempotencyKey(): string
{
    return 'test-'.bin2hex(random_bytes(12));
}

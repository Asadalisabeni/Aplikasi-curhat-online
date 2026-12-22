<?php

use App\Modules\Consent\Models\UserConsent;
use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;

it('registers a client, sends an email code and returns no tokens before verification', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload())
        ->assertStatus(202)
        ->assertExactJson(['status' => 'verification_sent']);

    $user = User::query()->where('email', 'rina@example.com')->firstOrFail();
    expect($user->status)->toBe(UserStatus::PendingVerification)
        ->and($user->hasRole('client'))->toBeTrue()
        ->and($this->otp->lastCodeFor('rina@example.com', OtpPurpose::EmailVerification))->not->toBeNull()
        ->and(UserConsent::query()->where('user_id', $user->id)->count())->toBe(3);
});

it('stores date of birth encrypted, not in plain text', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload())->assertStatus(202);

    $raw = DB::table('user_profiles')->value('date_of_birth');
    expect($raw)->not->toContain('1998-03-10');
});

it('verifies the email code and issues a token pair', function () {
    $data = registerAndVerify($this);

    expect($data['tokens'])->toHaveKeys(['access_token', 'refresh_token', 'access_token_expires_at'])
        ->and($data['user']['status'])->toBe('active')
        ->and($data['user']['email_verified'])->toBeTrue();
});

it('rejects users younger than the country minimum age (18 in Indonesia)', function () {
    $seventeen = now('Asia/Jakarta')->subYears(18)->addDay()->toDateString();

    $this->postJson('/api/v1/auth/register', registrationPayload(['date_of_birth' => $seventeen]))
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', config('app.url').'/problems/underage');

    expect(User::query()->count())->toBe(0);
});

it('accepts a user who turns 18 today', function () {
    $eighteen = now('Asia/Jakarta')->subYears(18)->toDateString();

    $this->postJson('/api/v1/auth/register', registrationPayload(['date_of_birth' => $eighteen]))->assertStatus(202);
});

it('rejects countries where the service is not launched', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload(['country_code' => 'SG']))
        ->assertStatus(422)
        ->assertJsonPath('type', config('app.url').'/problems/country-unavailable');
});

it('requires terms, privacy and the separate health-data consent', function () {
    $withoutHealth = array_values(array_slice(requiredConsentIds(), 0, 2));

    $this->postJson('/api/v1/auth/register', registrationPayload(['consents' => $withoutHealth]))
        ->assertStatus(422)
        ->assertJsonPath('type', config('app.url').'/problems/consent-required');
});

it('does not reveal whether an email is already registered', function () {
    User::factory()->create(['email' => 'rina@example.com']);

    $this->postJson('/api/v1/auth/register', registrationPayload())
        ->assertStatus(202)
        ->assertExactJson(['status' => 'verification_sent']);

    expect(User::query()->count())->toBe(1)
        ->and($this->otp->sent)->toBeEmpty();
});

it('lets the real mailbox owner take over an unverified registration', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload(['password' => 'attacker-chosen-pass']))->assertStatus(202);
    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/register', registrationPayload(['password' => 'owner-chosen-passphrase']))->assertStatus(202);

    $code = $this->otp->lastCodeFor('rina@example.com', OtpPurpose::EmailVerification);
    $this->postJson('/api/v1/auth/register/verify', ['email' => 'rina@example.com', 'code' => $code, 'device_name' => 'x'])->assertCreated();

    $this->postJson('/api/v1/auth/login', ['email' => 'rina@example.com', 'password' => 'attacker-chosen-pass', 'device_name' => 'x'])->assertStatus(401);
    $this->postJson('/api/v1/auth/login', ['email' => 'rina@example.com', 'password' => 'owner-chosen-passphrase', 'device_name' => 'x'])->assertOk();
});

it('validates input and returns problem+json with field errors', function () {
    $this->postJson('/api/v1/auth/register', ['email' => 'not-an-email', 'password' => 'short'])
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonStructure(['type', 'title', 'status', 'errors' => ['email', 'password', 'date_of_birth'], 'request_id']);
});

it('responds in English when asked', function () {
    $this->postJson('/api/v1/auth/register', registrationPayload(['country_code' => 'SG']), ['Accept-Language' => 'en'])
        ->assertJsonPath('title', 'The service is not yet available in this country.');
});

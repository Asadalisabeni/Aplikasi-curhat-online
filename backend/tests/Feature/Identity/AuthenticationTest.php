<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'budi@example.com']);
});

function login($test, string $password = 'correct-horse-battery', string $device = 'iPhone'): TestResponse
{
    return $test->postJson('/api/v1/auth/login', ['email' => 'BUDI@example.com', 'password' => $password, 'device_name' => $device]);
}

it('logs in with case-insensitive email and returns tokens', function () {
    login($this)->assertOk()->assertJsonStructure(['data' => ['user' => ['id', 'roles'], 'tokens' => ['access_token', 'refresh_token']]]);
});

it('rejects wrong passwords with a generic error and audits the failure', function () {
    login($this, 'wrong-password-123')->assertStatus(401)->assertJsonPath('type', config('app.url').'/problems/invalid-credentials');
    $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'whatever-123', 'device_name' => 'x'])
        ->assertStatus(401)->assertJsonPath('type', config('app.url').'/problems/invalid-credentials');

    expect(AuditLog::query()->where('action', 'auth.login_failed')->count())->toBe(2);
});

it('blocks suspended accounts at login and on authenticated routes', function () {
    $token = login($this)->json('data.tokens.access_token');
    $this->user->forceFill(['status' => 'suspended'])->save();

    login($this)->assertStatus(403);
    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(403);
});

it('rate limits login attempts', function () {
    foreach (range(1, 5) as $_) {
        login($this, 'wrong-password-123')->assertStatus(401);
    }
    login($this)->assertStatus(429)->assertJsonPath('type', config('app.url').'/problems/too-many-requests');
});

it('expires access tokens after 15 minutes', function () {
    $token = login($this)->json('data.tokens.access_token');
    $this->withToken($token)->getJson('/api/v1/me')->assertOk();

    $this->travel(16)->minutes();
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertStatus(401);
});

it('rotates refresh tokens and invalidates the previous access token', function () {
    $first = login($this)->json('data.tokens');

    $second = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $first['refresh_token']])->assertOk()->json('data.tokens');
    expect($second['refresh_token'])->not->toBe($first['refresh_token']);

    app('auth')->forgetGuards();
    $this->withToken($first['access_token'])->getJson('/api/v1/me')->assertStatus(401);
    app('auth')->forgetGuards();
    $this->withToken($second['access_token'])->getJson('/api/v1/me')->assertOk();
});

it('revokes the whole session family when a used refresh token is replayed', function () {
    $first = login($this)->json('data.tokens');
    $second = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $first['refresh_token']])->json('data.tokens');

    // Attacker replays the stolen first token.
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $first['refresh_token']])->assertStatus(401);

    // The legitimate holder's newer tokens are now dead too.
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $second['refresh_token']])->assertStatus(401);
    app('auth')->forgetGuards();
    $this->withToken($second['access_token'])->getJson('/api/v1/me')->assertStatus(401);

    expect(AuditLog::query()->where('action', 'auth.refresh_token_reuse_detected')->exists())->toBeTrue();
});

it('rejects expired refresh tokens', function () {
    $tokens = login($this)->json('data.tokens');
    $this->travel(31)->days();

    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertStatus(401);
});

it('logs out and kills the device session', function () {
    $tokens = login($this)->json('data.tokens');

    $this->withToken($tokens['access_token'])->postJson('/api/v1/auth/logout')->assertNoContent();
    app('auth')->forgetGuards();
    $this->withToken($tokens['access_token'])->getJson('/api/v1/me')->assertStatus(401);
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertStatus(401);
});

it('lists devices and lets the user revoke another device', function () {
    $phone = login($this, device: 'Phone')->json('data.tokens');
    $tablet = login($this, device: 'Tablet')->json('data.tokens');

    $devices = $this->withToken($phone['access_token'])->getJson('/api/v1/me/devices')->assertOk()->json('data');
    expect($devices)->toHaveCount(2);
    $tabletId = collect($devices)->firstWhere('device_name', 'Tablet')['id'];

    $this->withToken($phone['access_token'])->deleteJson("/api/v1/me/devices/{$tabletId}")->assertNoContent();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tablet['refresh_token']])->assertStatus(401);
});

it('does not let a user revoke another user\'s device', function () {
    $other = User::factory()->create(['email' => 'other@example.com']);
    $this->postJson('/api/v1/auth/login', ['email' => 'other@example.com', 'password' => 'correct-horse-battery', 'device_name' => 'Other'])->assertOk();
    $otherFamily = $other->refreshTokens()->value('family_id');

    $mine = login($this)->json('data.tokens');
    $this->withToken($mine['access_token'])->deleteJson("/api/v1/me/devices/{$otherFamily}")->assertNotFound();
    expect($other->refreshTokens()->whereNull('revoked_at')->exists())->toBeTrue();
});

it('resets the password with an email code and revokes all sessions', function () {
    $tokens = login($this)->json('data.tokens');

    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'budi@example.com'])->assertStatus(202);
    $code = $this->otp->lastCodeFor('budi@example.com', OtpPurpose::PasswordReset);

    $this->postJson('/api/v1/auth/password/reset', ['email' => 'budi@example.com', 'code' => $code, 'password' => 'a-brand-new-passphrase'])
        ->assertNoContent();

    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertStatus(401);
    login($this)->assertStatus(401);
    login($this, 'a-brand-new-passphrase')->assertOk();
});

it('gives the same forgot-password answer for unknown emails', function () {
    $this->postJson('/api/v1/auth/password/forgot', ['email' => 'unknown@example.com'])
        ->assertStatus(202)->assertExactJson(['status' => 'reset_code_sent_if_account_exists']);
    expect($this->otp->sent)->toBeEmpty();
});

it('does not expose sensitive fields in /me', function () {
    $token = login($this)->json('data.tokens.access_token');

    $this->withToken($token)->getJson('/api/v1/me')->assertOk()
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.app_authentication_secret')
        ->assertJsonMissingPath('data.date_of_birth');
});

it('echoes a request id header', function () {
    $this->getJson('/api/v1/me', ['X-Request-Id' => 'abc12345-test'])
        ->assertStatus(401)
        ->assertHeader('X-Request-Id', 'abc12345-test')
        ->assertJsonPath('request_id', 'abc12345-test');
});

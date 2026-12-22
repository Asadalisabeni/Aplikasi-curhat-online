<?php

use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->token = $this->user->createToken('t', ['*'], now()->addMinutes(15))->plainTextToken;
});

it('verifies a phone number with an SMS code', function () {
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '+6281234567890'])->assertStatus(202);
    $code = $this->otp->lastCodeFor('+6281234567890', OtpPurpose::PhoneVerification);

    $this->withToken($this->token)->postJson('/api/v1/auth/phone/verify', ['phone' => '+6281234567890', 'code' => $code])
        ->assertOk()->assertJsonPath('data.phone_verified', true);
});

it('locks a code after five wrong attempts', function () {
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '+6281234567890']);
    $code = $this->otp->lastCodeFor('+6281234567890', OtpPurpose::PhoneVerification);
    $wrong = $code === '000000' ? '111111' : '000000';

    // Send + verify share a 5/minute limit, so spread the attempts over time; codes live 5 minutes.
    foreach (range(1, 5) as $i) {
        if ($i === 4) {
            $this->travel(61)->seconds();
        }
        $this->withToken($this->token)->postJson('/api/v1/auth/phone/verify', ['phone' => '+6281234567890', 'code' => $wrong])->assertStatus(422);
    }
    $this->travel(61)->seconds();
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/verify', ['phone' => '+6281234567890', 'code' => $code])->assertStatus(422);
});

it('expires codes after five minutes', function () {
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '+6281234567890']);
    $code = $this->otp->lastCodeFor('+6281234567890', OtpPurpose::PhoneVerification);
    $this->travel(6)->minutes();

    $this->withToken($this->token)->postJson('/api/v1/auth/phone/verify', ['phone' => '+6281234567890', 'code' => $code])->assertStatus(422);
});

it('enforces a resend cooldown', function () {
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '+6281234567890'])->assertStatus(202);
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '+6281234567890'])->assertStatus(429);
});

it('only accepts E.164 phone numbers', function () {
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '081234567890'])->assertStatus(422);
});

it('stores destinations hashed, never in plain text', function () {
    $this->withToken($this->token)->postJson('/api/v1/auth/phone/send', ['phone' => '+6281234567890']);

    expect(DB::table('otp_challenges')->value('destination_hash'))->not->toContain('6281234567890');
});

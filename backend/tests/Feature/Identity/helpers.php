<?php

use App\Modules\Consent\Models\PolicyDocument;
use App\Modules\Identity\Domain\OtpPurpose;

function requiredConsentIds(string $locale = 'id'): array
{
    return PolicyDocument::query()
        ->where('country_code', 'ID')->where('locale', $locale)
        ->whereIn('type', ['terms', 'privacy', 'health_data'])
        ->pluck('id')->all();
}

function registrationPayload(array $overrides = []): array
{
    return array_merge([
        'email' => 'Rina@Example.com',
        'password' => 'a-long-enough-passphrase',
        'date_of_birth' => '1998-03-10',
        'country_code' => 'ID',
        'locale' => 'id',
        'timezone' => 'Asia/Jakarta',
        'display_name' => 'Rina',
        'consents' => requiredConsentIds(),
    ], $overrides);
}

/** Registers + verifies and returns the token payload. */
function registerAndVerify($test, string $email = 'rina@example.com', string $device = 'Pixel 8'): array
{
    $test->postJson('/api/v1/auth/register', registrationPayload(['email' => $email]))->assertStatus(202);
    $code = $test->otp->lastCodeFor($email, OtpPurpose::EmailVerification);

    return $test->postJson('/api/v1/auth/register/verify', [
        'email' => $email, 'code' => $code, 'device_name' => $device,
    ])->assertCreated()->json('data');
}

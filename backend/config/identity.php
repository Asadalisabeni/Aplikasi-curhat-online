<?php

return [
    'access_token_ttl_minutes' => (int) env('IDENTITY_ACCESS_TTL_MINUTES', 15),
    'refresh_token_ttl_days' => (int) env('IDENTITY_REFRESH_TTL_DAYS', 30),

    'otp' => [
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'resend_cooldown_seconds' => 60,
    ],

    // Checks new passwords against known breaches (k-anonymity API). Disabled in tests to avoid network calls.
    'check_breached_passwords' => (bool) env('IDENTITY_CHECK_BREACHED_PASSWORDS', true),
];

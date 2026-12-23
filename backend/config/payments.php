<?php

return [
    /*
     * "xendit" or "fake". "fake" simulates a gateway for local development and tests and is refused in production.
     */
    'gateway' => env('PAYMENT_GATEWAY', 'fake'),

    // Minutes a payment session stays open (Xendit requires at least 10). The slot stays reserved as long.
    'session_minutes' => (int) env('PAYMENT_SESSION_MINUTES', 15),

    // Neutral text shown on the payment page and bank statements: never mention mental health (privacy, D-14).
    'statement_description' => env('PAYMENT_STATEMENT_DESCRIPTION', 'Pembayaran layanan'),

    'xendit' => [
        'base_url' => env('XENDIT_BASE_URL', 'https://api.xendit.co'),
        'secret_key' => env('XENDIT_SECRET_KEY'),
        'webhook_token' => env('XENDIT_WEBHOOK_TOKEN'),
        'refund_api_version' => '2024-11-11',
        'timeout_seconds' => 15,
    ],
];

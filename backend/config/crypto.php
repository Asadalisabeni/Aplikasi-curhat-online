<?php

/*
 * Field-level encryption keys, one key ring per data class (docs/02-architecture/database-erd.md §1).
 *
 * Format per env var: "<keyId>:<base64 32-byte key>[,<oldKeyId>:<base64>...]" — the FIRST entry encrypts,
 * all entries decrypt (rotation). Generate a key with:  php artisan crypto:generate-key
 *
 * Production: these values are injected from the cloud secret manager / KMS-decrypted data keys,
 * never committed. Outside production, missing rings fall back to keys derived from APP_KEY.
 */
return [
    'rings' => [
        'personal' => env('FIELD_KEYS_PERSONAL'),
        'clinical' => env('FIELD_KEYS_CLINICAL'),
        'messages' => env('FIELD_KEYS_MESSAGES'),
        'identity_docs' => env('FIELD_KEYS_IDENTITY_DOCS'),
        'finance' => env('FIELD_KEYS_FINANCE'),
    ],
];

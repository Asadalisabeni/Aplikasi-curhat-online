<?php

return [
    // Private disk for encrypted credential documents. Staging/production: an S3 disk (bucket from Terraform).
    'credentials_disk' => env('PROFESSIONAL_CREDENTIALS_DISK', 'local'),
    'credential_max_kb' => 5120,
    'max_credentials' => 10,
    'languages' => ['id', 'en', 'jv', 'su', 'ms', 'zh', 'ar'],
];

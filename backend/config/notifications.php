<?php

return [
    // "log" until Firebase credentials exist (DL-007); "fcm" needs FIREBASE_CREDENTIALS (path to the service account JSON).
    'push_driver' => env('PUSH_DRIVER', 'log'),
    'firebase_credentials' => env('FIREBASE_CREDENTIALS'),
];

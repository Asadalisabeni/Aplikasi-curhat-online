<?php

return [
    // Voice/video provider (DL-004). Secrets come from the environment only.
    'livekit' => [
        'url' => env('LIVEKIT_URL'),
        'api_key' => env('LIVEKIT_API_KEY'),
        'api_secret' => env('LIVEKIT_API_SECRET'),
    ],
    'message_max_chars' => 4000,
];

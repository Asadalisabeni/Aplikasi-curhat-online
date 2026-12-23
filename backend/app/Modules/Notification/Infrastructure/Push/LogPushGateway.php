<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Push;

use Illuminate\Support\Facades\Log;

/** Used until Firebase credentials exist (DL-007): records that a push would have been sent, never the token. */
final class LogPushGateway implements PushGateway
{
    public function name(): string
    {
        return 'log';
    }

    public function send(string $token, string $platform, string $title, string $body): bool
    {
        Log::info('push.would_send', ['platform' => $platform, 'title' => $title]);

        return true;
    }
}

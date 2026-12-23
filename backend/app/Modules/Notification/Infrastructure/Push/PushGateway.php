<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Push;

interface PushGateway
{
    public function name(): string;

    /** @return bool false when the token is no longer valid (it will be removed) */
    public function send(string $token, string $platform, string $title, string $body): bool;
}

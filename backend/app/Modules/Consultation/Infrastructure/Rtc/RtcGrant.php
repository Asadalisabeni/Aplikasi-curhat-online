<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Infrastructure\Rtc;

use Carbon\CarbonImmutable;

final readonly class RtcGrant
{
    public function __construct(
        public string $provider,
        public string $url,
        public string $room,
        public string $token,
        public CarbonImmutable $expiresAt,
    ) {}
}

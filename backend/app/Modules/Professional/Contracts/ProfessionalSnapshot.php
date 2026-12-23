<?php

declare(strict_types=1);

namespace App\Modules\Professional\Contracts;

final readonly class ProfessionalSnapshot
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $countryCode,
        public string $timezone,
        public bool $isBookable,
        public string $categoryCode = '',
        public bool $isVerified = false,
    ) {}
}

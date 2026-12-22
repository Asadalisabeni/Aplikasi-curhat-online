<?php

declare(strict_types=1);

namespace App\Modules\Region\Contracts;

final readonly class CountryInfo
{
    public function __construct(
        public string $code,
        public string $currency,
        public string $defaultLocale,
        public string $defaultTimezone,
        public int $minimumAge,
    ) {}
}

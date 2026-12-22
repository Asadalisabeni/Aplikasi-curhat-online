<?php

declare(strict_types=1);

namespace App\Modules\Professional\Contracts;

/**
 * An offering that can be booked right now: verified professional accepting bookings,
 * active offering, consultation method enabled.
 */
final readonly class BookableOffering
{
    public function __construct(
        public string $professionalId,
        public string $professionalUserId,
        public string $offeringId,
        public string $method,
        public int $durationMin,
        public int $priceMinor,
        public string $currency,
        public string $timezone,
        public string $countryCode,
    ) {}
}

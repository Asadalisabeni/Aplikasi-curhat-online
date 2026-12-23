<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

use Carbon\CarbonImmutable;

final readonly class CheckoutRequest
{
    public function __construct(
        public string $referenceId,  // our payment transaction id; makes retries at the gateway idempotent
        public int $amountMinor,
        public string $currency,
        public string $countryCode,
        public string $description,  // neutral text only: no health information (D-14)
        public CarbonImmutable $expiresAt,
    ) {}
}

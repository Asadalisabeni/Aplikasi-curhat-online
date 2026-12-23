<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

final readonly class RefundCommand
{
    public function __construct(
        public string $referenceId,   // our refund reference; unique at the gateway
        public string $paymentId,     // gateway payment id of the captured payment
        public int $amountMinor,
        public string $currency,
        public string $reason,        // CANCELLATION | DUPLICATE | REQUESTED_BY_CUSTOMER | OTHERS
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

final readonly class RefundOutcome
{
    public const SUCCEEDED = 'succeeded';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    /** The payment channel cannot be refunded through the API: finance refunds by bank transfer. */
    public const UNSUPPORTED = 'unsupported';

    public function __construct(public string $status, public ?string $gatewayRef = null, public ?string $failureCode = null) {}
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

final readonly class SessionState
{
    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const EXPIRED = 'expired';

    public const CANCELED = 'canceled';

    public function __construct(public string $status, public ?string $paymentId = null) {}
}

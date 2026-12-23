<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

use Carbon\CarbonImmutable;

final readonly class GatewaySession
{
    public function __construct(public string $ref, public string $checkoutUrl, public CarbonImmutable $expiresAt) {}
}

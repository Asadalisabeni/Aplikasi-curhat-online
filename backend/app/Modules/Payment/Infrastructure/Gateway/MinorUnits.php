<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

use InvalidArgumentException;

/** Converts our ISO 4217 minor units to the whole currency units a gateway API expects. */
final class MinorUnits
{
    private const EXPONENT = ['IDR' => 2, 'USD' => 2, 'SGD' => 2, 'MYR' => 2, 'PHP' => 2, 'THB' => 2, 'VND' => 0, 'JPY' => 0];

    public static function toMajor(int $minor, string $currency): int
    {
        $factor = 10 ** (self::EXPONENT[$currency] ?? throw new InvalidArgumentException("Unsupported currency {$currency}."));
        if ($minor % $factor !== 0) {
            throw new InvalidArgumentException("{$currency} amounts must be whole units for the gateway.");
        }

        return intdiv($minor, $factor);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

use InvalidArgumentException;

/**
 * The only place commission is computed (payment-and-commission.md §4):
 * platform = round_half_up(gross × bps / 10 000), professional = gross − platform, so the parts always sum to gross.
 */
final class Commission
{
    public const DEFAULT_BPS = 1000; // 10 % platform / 90 % professional

    /** @return array{platform: int, professional: int} */
    public static function split(int $grossMinor, int $bps): array
    {
        if ($grossMinor < 0 || $bps < 0 || $bps > 10000) {
            throw new InvalidArgumentException('Gross must be ≥ 0 and commission between 0 and 10 000 bps.');
        }
        $platform = intdiv($grossMinor * $bps + 5000, 10000);

        return ['platform' => $platform, 'professional' => $grossMinor - $platform];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

/** Display helper: ISO 4217 minor units → "Rp150.000". Never used for calculations. */
final class Rupiah
{
    public static function format(int|string|null $minor, string $currency = 'IDR'): string
    {
        $value = (int) $minor / 100;

        return ($currency === 'IDR' ? 'Rp' : $currency.' ').number_format($value, $currency === 'IDR' ? 0 : 2, ',', '.');
    }
}

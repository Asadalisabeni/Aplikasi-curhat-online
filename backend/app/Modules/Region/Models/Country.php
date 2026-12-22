<?php

declare(strict_types=1);

namespace App\Modules\Region\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $code ISO 3166-1 alpha-2
 * @property array<string, string> $name localized names keyed by locale
 * @property string $currency ISO 4217
 * @property string $default_locale
 * @property string $default_timezone IANA
 * @property int $minimum_age minimum age to self-register (no guardian flow in MVP, DL-001)
 * @property bool $is_active
 */
final class Country extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['name' => 'array', 'is_active' => 'boolean', 'minimum_age' => 'integer'];
    }
}

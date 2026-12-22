<?php

declare(strict_types=1);

namespace App\Modules\Settings\Infrastructure;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Settings\Contracts\Settings;
use App\Modules\Settings\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

final class DatabaseSettings implements Settings
{
    private const VERSION_KEY = 'settings:version';

    public function __construct(private readonly AuditLogger $audit) {}

    public function get(string $key, ?string $countryCode = null, mixed $default = null): mixed
    {
        $country = $countryCode !== null ? strtoupper($countryCode) : null;

        /** @var array{found: bool, value: mixed} $hit */
        $hit = Cache::remember(self::cacheKey($key, $country), 300, function () use ($key, $country): array {
            $row = SystemSetting::query()->where('key', $key)
                ->where(fn ($q) => $country === null ? $q->whereNull('country_code') : $q->where('country_code', $country)->orWhereNull('country_code'))
                ->orderByRaw('CASE WHEN country_code IS NULL THEN 1 ELSE 0 END')
                ->first();

            return ['found' => $row !== null, 'value' => $row?->value];
        });

        return $hit['found'] ? $hit['value'] : $default;
    }

    public function set(string $key, mixed $value, ?string $countryCode, ?string $actorId): void
    {
        $country = $countryCode !== null ? strtoupper($countryCode) : null;
        $before = SystemSetting::query()->where('key', $key)->where('country_code', $country)->first()?->value;

        SystemSetting::query()->updateOrCreate(['key' => $key, 'country_code' => $country], ['value' => $value]);
        // Bump the version: invalidates every cached lookup, including country fallbacks to global values.
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);

        $this->audit->record('settings.changed', $actorId, 'system_setting', $key, [
            'country_code' => $country, 'from' => $before, 'to' => $value,
        ]);
    }

    private static function cacheKey(string $key, ?string $country): string
    {
        return 'settings:v'.(int) Cache::get(self::VERSION_KEY, 0).':'.$key.':'.($country ?? '*');
    }
}

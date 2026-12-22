<?php

declare(strict_types=1);

namespace App\Modules\Settings\Infrastructure;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Settings\Contracts\FeatureFlags;
use App\Modules\Settings\Models\FeatureFlag;
use Illuminate\Support\Facades\Cache;

final class DatabaseFeatureFlags implements FeatureFlags
{
    private const CACHE_KEY = 'settings:feature_flags';

    public function __construct(private readonly AuditLogger $audit) {}

    public function enabled(string $flag, ?string $countryCode = null): bool
    {
        return $this->all($countryCode)[$flag] ?? false;
    }

    public function all(?string $countryCode = null): array
    {
        /** @var list<array{key: string, country_code: string|null, enabled: bool}> $rows */
        $rows = Cache::remember(self::CACHE_KEY, 300, fn () => FeatureFlag::query()
            ->get(['key', 'country_code', 'enabled'])->map(fn (FeatureFlag $f) => [
                'key' => $f->key, 'country_code' => $f->country_code, 'enabled' => $f->enabled,
            ])->all());

        $result = [];
        foreach ($rows as $row) {
            if ($row['country_code'] === null) {
                $result[$row['key']] ??= $row['enabled'];
            }
        }
        if ($countryCode !== null) {
            foreach ($rows as $row) {
                if ($row['country_code'] === strtoupper($countryCode)) {
                    $result[$row['key']] = $row['enabled'];
                }
            }
        }
        ksort($result);

        return $result;
    }

    public function set(string $flag, bool $enabled, ?string $countryCode, ?string $actorId): void
    {
        $country = $countryCode !== null ? strtoupper($countryCode) : null;
        $before = FeatureFlag::query()->where('key', $flag)->where('country_code', $country)->value('enabled');

        FeatureFlag::query()->updateOrCreate(['key' => $flag, 'country_code' => $country], ['enabled' => $enabled]);
        Cache::forget(self::CACHE_KEY);

        $this->audit->record('settings.feature_flag_changed', $actorId, 'feature_flag', $flag, [
            'country_code' => $country, 'from' => $before, 'to' => $enabled,
        ]);
    }
}

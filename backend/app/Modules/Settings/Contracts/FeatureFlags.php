<?php

declare(strict_types=1);

namespace App\Modules\Settings\Contracts;

interface FeatureFlags
{
    /** Country override wins over the global value; unknown flags are OFF (fail closed). */
    public function enabled(string $flag, ?string $countryCode = null): bool;

    /** @return array<string, bool> */
    public function all(?string $countryCode = null): array;

    public function set(string $flag, bool $enabled, ?string $countryCode, ?string $actorId): void;
}

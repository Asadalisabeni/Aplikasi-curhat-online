<?php

declare(strict_types=1);

namespace App\Modules\Settings\Contracts;

interface Settings
{
    /** Country override wins over the global value. */
    public function get(string $key, ?string $countryCode = null, mixed $default = null): mixed;

    public function set(string $key, mixed $value, ?string $countryCode, ?string $actorId): void;
}

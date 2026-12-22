<?php

declare(strict_types=1);

namespace App\Modules\Region\Infrastructure;

use App\Modules\Region\Contracts\CountryDirectory;
use App\Modules\Region\Contracts\CountryInfo;
use App\Modules\Region\Models\Country;

final class EloquentCountryDirectory implements CountryDirectory
{
    public function findActive(string $code): ?CountryInfo
    {
        $country = Country::query()->where('code', strtoupper($code))->where('is_active', true)->first();

        return $country === null ? null : self::toInfo($country);
    }

    public function allActive(): array
    {
        return Country::query()->where('is_active', true)->orderBy('code')->get()
            ->map(fn (Country $c) => self::toInfo($c))->values()->all();
    }

    private static function toInfo(Country $country): CountryInfo
    {
        return new CountryInfo(
            code: $country->code,
            currency: $country->currency,
            defaultLocale: $country->default_locale,
            defaultTimezone: $country->default_timezone,
            minimumAge: $country->minimum_age,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Settings\Http\Controllers;

use App\Modules\Region\Contracts\CountryDirectory;
use App\Modules\Settings\Contracts\FeatureFlags;
use App\Modules\Settings\Contracts\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public app bootstrap: launched countries, enabled features and minimum app versions.
 */
final class BootstrapController
{
    public function __invoke(Request $request, CountryDirectory $countries, FeatureFlags $flags, Settings $settings): JsonResponse
    {
        $data = $request->validate(['country' => ['nullable', 'string', 'size:2']]);
        $country = isset($data['country']) ? strtoupper($data['country']) : null;

        return new JsonResponse(['data' => [
            'countries' => array_map(fn ($c) => [
                'code' => $c->code,
                'currency' => $c->currency,
                'default_locale' => $c->defaultLocale,
                'default_timezone' => $c->defaultTimezone,
                'minimum_age' => $c->minimumAge,
            ], $countries->allActive()),
            'features' => $flags->all($country),
            'min_supported_version' => $settings->get('app.min_supported_version'),
            'supported_locales' => config('app.supported_locales'),
        ]]);
    }
}

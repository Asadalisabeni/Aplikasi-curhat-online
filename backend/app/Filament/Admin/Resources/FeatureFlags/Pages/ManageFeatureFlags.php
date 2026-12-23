<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\FeatureFlags\Pages;

use App\Filament\Admin\Resources\FeatureFlags\FeatureFlagResource;
use Filament\Resources\Pages\ManageRecords;

final class ManageFeatureFlags extends ManageRecords
{
    protected static string $resource = FeatureFlagResource::class;
}

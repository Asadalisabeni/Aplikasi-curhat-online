<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SystemSettings\Pages;

use App\Filament\Admin\Resources\SystemSettings\SystemSettingResource;
use Filament\Resources\Pages\ManageRecords;

final class ManageSystemSettings extends ManageRecords
{
    protected static string $resource = SystemSettingResource::class;
}

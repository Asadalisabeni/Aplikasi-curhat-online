<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\EmergencyResources\Pages;

use App\Filament\Admin\Resources\EmergencyResources\EmergencyResourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

final class ManageEmergencyResources extends ManageRecords
{
    protected static string $resource = EmergencyResourceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}

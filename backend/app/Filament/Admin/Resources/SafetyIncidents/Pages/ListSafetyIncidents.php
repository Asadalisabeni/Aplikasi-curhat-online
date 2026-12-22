<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SafetyIncidents\Pages;

use App\Filament\Admin\Resources\SafetyIncidents\SafetyIncidentResource;
use Filament\Resources\Pages\ListRecords;

final class ListSafetyIncidents extends ListRecords
{
    protected static string $resource = SafetyIncidentResource::class;
}

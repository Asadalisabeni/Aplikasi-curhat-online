<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BreakGlassGrants\Pages;

use App\Filament\Admin\Resources\BreakGlassGrants\BreakGlassGrantResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewBreakGlassGrant extends ViewRecord
{
    protected static string $resource = BreakGlassGrantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BreakGlassGrantResource::openAction(),
            BreakGlassGrantResource::approveAction(),
            BreakGlassGrantResource::rejectAction(),
            BreakGlassGrantResource::revokeAction(),
        ];
    }
}

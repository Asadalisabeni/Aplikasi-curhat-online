<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BreakGlassGrants\Pages;

use App\Filament\Admin\Resources\BreakGlassGrants\BreakGlassGrantResource;
use Filament\Resources\Pages\ListRecords;

final class ListBreakGlassGrants extends ListRecords
{
    protected static string $resource = BreakGlassGrantResource::class;

    protected function getHeaderActions(): array
    {
        return [BreakGlassGrantResource::requestAction(), BreakGlassGrantResource::exportAction()];
    }
}

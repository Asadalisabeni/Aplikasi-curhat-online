<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Settlements\Pages;

use App\Filament\Admin\Resources\Settlements\SettlementResource;
use Filament\Resources\Pages\ManageRecords;

final class ManageSettlements extends ManageRecords
{
    protected static string $resource = SettlementResource::class;

    protected function getHeaderActions(): array
    {
        return [SettlementResource::recordAction()];
    }
}

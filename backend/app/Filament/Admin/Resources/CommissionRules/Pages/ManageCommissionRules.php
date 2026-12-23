<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CommissionRules\Pages;

use App\Filament\Admin\Resources\CommissionRules\CommissionRuleResource;
use Filament\Resources\Pages\ManageRecords;

final class ManageCommissionRules extends ManageRecords
{
    protected static string $resource = CommissionRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CommissionRuleResource::proposeAction()];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\LedgerAccounts\Pages;

use App\Filament\Admin\Resources\LedgerAccounts\LedgerAccountResource;
use Filament\Resources\Pages\ManageRecords;

final class ManageLedgerAccounts extends ManageRecords
{
    protected static string $resource = LedgerAccountResource::class;
}

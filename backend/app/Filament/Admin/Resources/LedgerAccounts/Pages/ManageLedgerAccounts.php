<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\LedgerAccounts\Pages;

use App\Filament\Admin\Resources\LedgerAccounts\LedgerAccountResource;
use App\Filament\Admin\Support\CsvExport;
use App\Modules\Identity\Domain\Permission;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\DB;

final class ManageLedgerAccounts extends ManageRecords
{
    protected static string $resource = LedgerAccountResource::class;

    protected function getHeaderActions(): array
    {
        // Trial balance for the period: debit and credit movements per account, from posted journals.
        return [CsvExport::action('ledger-trial-balance',
            ['code', 'owner_id', 'currency', 'debit_minor', 'credit_minor', 'net_debit_minor'],
            fn (CarbonImmutable $from, CarbonImmutable $until) => DB::table('ledger_entries')
                ->join('ledger_journals', 'ledger_journals.id', '=', 'ledger_entries.journal_id')
                ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.account_id')
                ->where('ledger_journals.posted_at', '>=', $from)->where('ledger_journals.posted_at', '<', $until)
                ->groupBy('ledger_accounts.code', 'ledger_accounts.owner_id', 'ledger_accounts.currency')
                ->orderBy('ledger_accounts.code')->orderBy('ledger_accounts.owner_id')
                ->selectRaw('ledger_accounts.code, ledger_accounts.owner_id, ledger_accounts.currency, SUM(debit_minor) AS d, SUM(credit_minor) AS c')
                ->get()->map(fn ($r) => [(string) $r->code, $r->owner_id, (string) $r->currency, (int) $r->d, (int) $r->c, (int) $r->d - (int) $r->c]),
            Permission::FinanceView)];
    }
}

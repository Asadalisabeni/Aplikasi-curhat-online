<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Withdrawals\Pages;

use App\Filament\Admin\Resources\Withdrawals\WithdrawalResource;
use App\Filament\Admin\Support\CsvExport;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Models\WithdrawalRequest;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\ListRecords;

final class ListWithdrawals extends ListRecords
{
    protected static string $resource = WithdrawalResource::class;

    protected function getHeaderActions(): array
    {
        // Last four digits only: the full account number stays in the audited detail page.
        return [CsvExport::action('withdrawals',
            ['reference', 'created_at', 'status', 'currency', 'amount_minor', 'fee_minor', 'professional_id', 'bank_code', 'account_last4', 'approved_at', 'completed_at', 'bank_reference'],
            fn (CarbonImmutable $from, CarbonImmutable $until) => WithdrawalRequest::query()->where('created_at', '>=', $from)->where('created_at', '<', $until)
                ->orderBy('created_at')->lazy(500)->map(fn (WithdrawalRequest $w) => [
                    $w->reference, $w->created_at->toIso8601String(), $w->status->value, $w->currency, $w->amount_minor, $w->fee_minor,
                    $w->professional_id, $w->bank_code, $w->account_last4, $w->approved_at?->toIso8601String(), $w->completed_at?->toIso8601String(), $w->bank_reference,
                ]),
            Permission::FinanceView)];
    }
}

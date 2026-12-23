<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Withdrawals\Pages;

use App\Filament\Admin\Resources\Withdrawals\WithdrawalResource;
use App\Modules\Audit\Contracts\AuditLogger;
use Filament\Resources\Pages\ViewRecord;

final class ViewWithdrawal extends ViewRecord
{
    protected static string $resource = WithdrawalResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        app(AuditLogger::class)->record('withdrawal.viewed', (string) auth()->id(), 'withdrawal', (string) $this->getRecord()->getKey());
    }

    protected function getHeaderActions(): array
    {
        return [WithdrawalResource::approveAction(), WithdrawalResource::completeAction(), WithdrawalResource::rejectAction()];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Support\Rupiah;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Domain\RefundStatus;
use App\Modules\Payment\Domain\WithdrawalStatus;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\Refund;
use App\Modules\Payment\Models\WithdrawalRequest;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

final class FinanceStats extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::FinanceView->value) ?? false;
    }

    protected function getStats(): array
    {
        $paid = Order::query()->whereNotNull('paid_at')->where('paid_at', '>', now()->subDays(30))->where('currency', 'IDR');

        return [
            Stat::make('Pembayaran masuk (30 hari)', Rupiah::format((int) (clone $paid)->sum('gross_minor'))),
            Stat::make('Komisi platform (30 hari)', Rupiah::format((int) (clone $paid)->sum('platform_fee_minor')))->description('sebelum refund'),
            Stat::make('Pencairan menunggu', (string) WithdrawalRequest::query()->whereIn('status', [WithdrawalStatus::Requested->value, WithdrawalStatus::Approved->value])->count()),
            Stat::make('Refund manual menunggu', (string) Refund::query()->where('status', RefundStatus::ManualRequired->value)->count()),
        ];
    }
}

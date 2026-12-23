<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Orders\Pages;

use App\Filament\Admin\Resources\Orders\OrderResource;
use App\Filament\Admin\Support\CsvExport;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Models\Order;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\ListRecords;

final class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CsvExport::action('payments',
            ['reference', 'created_at', 'paid_at', 'status', 'currency', 'gross_minor', 'commission_bps', 'platform_fee_minor', 'professional_amount_minor', 'refunded_minor', 'professional_id', 'earnings_released_at'],
            fn (CarbonImmutable $from, CarbonImmutable $until) => Order::query()->where('created_at', '>=', $from)->where('created_at', '<', $until)
                ->orderBy('created_at')->lazy(500)->map(fn (Order $o) => [
                    $o->reference, $o->created_at->toIso8601String(), $o->paid_at?->toIso8601String(), $o->status->value, $o->currency,
                    $o->gross_minor, $o->commission_bps, $o->platform_fee_minor, $o->professional_amount_minor, $o->refunded_minor,
                    $o->professional_id, $o->earnings_released_at?->toIso8601String(),
                ]),
            Permission::FinanceView)];
    }
}

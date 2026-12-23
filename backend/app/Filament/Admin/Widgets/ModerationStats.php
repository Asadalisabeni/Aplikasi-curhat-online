<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Review\Domain\ReportStatus;
use App\Modules\Review\Models\ReviewReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

final class ModerationStats extends StatsOverviewWidget
{
    protected static ?int $sort = 5;

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::ModerationManage->value) ?? false;
    }

    protected function getStats(): array
    {
        return [Stat::make('Laporan ulasan terbuka', (string) ReviewReport::query()->where('status', ReportStatus::Open->value)->count())];
    }
}

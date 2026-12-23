<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Models\ProfessionalProfile;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

final class VerificationStats extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::ProfessionalsVerify->value) ?? false;
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Menunggu verifikasi', (string) ProfessionalProfile::query()->where('verification_status', VerificationStatus::Submitted->value)->count()),
        ];
    }
}

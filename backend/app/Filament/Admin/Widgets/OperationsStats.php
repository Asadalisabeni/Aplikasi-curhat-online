<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Identity\Domain\RoleName;
use App\Modules\Identity\Models\User;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Models\ProfessionalProfile;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Operational counts only (P3 data): no names, no clinical information. */
final class OperationsStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::BookingsView->value) ?? false;
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Klien', (string) User::role(RoleName::Client->value)->count()),
            Stat::make('Profesional terverifikasi', (string) ProfessionalProfile::query()->where('verification_status', VerificationStatus::Verified->value)->count()),
            Stat::make('Janji terkonfirmasi mendatang', (string) Appointment::query()->where('status', AppointmentStatus::Confirmed->value)->where('starts_at', '>', now())->count()),
            Stat::make('Sesi selesai (30 hari)', (string) Appointment::query()->where('status', AppointmentStatus::Completed->value)->where('ends_at', '>', now()->subDays(30))->count()),
        ];
    }
}

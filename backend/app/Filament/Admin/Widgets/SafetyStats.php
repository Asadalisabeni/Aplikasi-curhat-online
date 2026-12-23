<?php

declare(strict_types=1);

namespace App\Filament\Admin\Widgets;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Safety\Domain\BreakGlassStatus;
use App\Modules\Safety\Domain\IncidentStatus;
use App\Modules\Safety\Domain\Severity;
use App\Modules\Safety\Models\BreakGlassGrant;
use App\Modules\Safety\Models\SafetyIncident;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Counts only. Incident counts for safety officers; pending break-glass decisions for approvers. */
final class SafetyStats extends StatsOverviewWidget
{
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        $u = auth()->user();

        return $u !== null && ($u->can(Permission::IncidentsReview->value) || $u->can(Permission::BreakGlassApprove->value));
    }

    protected function getStats(): array
    {
        $u = auth()->user();
        $stats = [];
        if ($u?->can(Permission::IncidentsReview->value)) {
            $open = SafetyIncident::query()->where('status', '!=', IncidentStatus::Closed->value);
            $stats[] = Stat::make('Insiden terbuka', (string) (clone $open)->count());
            $stats[] = Stat::make('Insiden kritis terbuka', (string) (clone $open)->where('severity', Severity::Critical->value)->count())->color('danger');
        }
        if ($u?->can(Permission::BreakGlassApprove->value)) {
            $stats[] = Stat::make('Break-glass menunggu keputusan', (string) BreakGlassGrant::query()->where('status', BreakGlassStatus::Requested->value)->count());
        }

        return $stats;
    }
}

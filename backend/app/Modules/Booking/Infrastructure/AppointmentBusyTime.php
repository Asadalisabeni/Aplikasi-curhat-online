<?php

declare(strict_types=1);

namespace App\Modules\Booking\Infrastructure;

use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Scheduling\Contracts\BusyTimeProvider;
use Carbon\CarbonImmutable;

final class AppointmentBusyTime implements BusyTimeProvider
{
    public function busyIntervals(string $professionalId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Appointment::query()
            ->where('professional_id', $professionalId)
            ->whereIn('status', AppointmentStatus::BLOCKING)
            // A hold past its payment window no longer occupies time, even before the expiry job runs.
            ->where(fn ($q) => $q->where('status', '!=', AppointmentStatus::Held->value)->orWhere('hold_expires_at', '>=', now()))
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)
            ->get(['starts_at', 'ends_at'])
            ->map(fn (Appointment $a) => [$a->starts_at->toImmutable()->utc(), $a->ends_at->toImmutable()->utc()])
            ->values()->all();
    }
}

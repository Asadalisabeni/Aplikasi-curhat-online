<?php

declare(strict_types=1);

namespace App\Modules\Booking\Infrastructure;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Booking\Contracts\AppointmentSnapshot;
use App\Modules\Booking\Models\Appointment;
use Carbon\CarbonImmutable;

final class EloquentAppointmentDirectory implements AppointmentDirectory
{
    public function __construct(private readonly AppointmentBooking $booking) {}

    public function find(string $appointmentId): ?AppointmentSnapshot
    {
        $a = Appointment::query()->find($appointmentId);

        return $a === null ? null : new AppointmentSnapshot(
            id: $a->id,
            clientId: $a->client_id,
            professionalId: $a->professional_id,
            method: $a->method,
            durationMin: $a->duration_min,
            startsAt: CarbonImmutable::instance($a->starts_at),
            endsAt: CarbonImmutable::instance($a->ends_at),
            status: $a->status,
        );
    }

    public function markInProgress(string $appointmentId, string $actorId): void
    {
        $this->booking->start(Appointment::query()->findOrFail($appointmentId), $actorId);
    }

    public function markCompleted(string $appointmentId, ?string $actorId, ?string $reason = null): void
    {
        $this->booking->complete(Appointment::query()->findOrFail($appointmentId), $actorId, $reason);
    }
}

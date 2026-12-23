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
        return Appointment::query()->find($appointmentId)?->toSnapshot();
    }

    public function markInProgress(string $appointmentId, string $actorId): void
    {
        $this->booking->start(Appointment::query()->findOrFail($appointmentId), $actorId);
    }

    public function markCompleted(string $appointmentId, ?string $actorId, ?string $reason = null): void
    {
        $this->booking->complete(Appointment::query()->findOrFail($appointmentId), $actorId, $reason);
    }

    public function markPendingPayment(string $appointmentId, string $clientId, CarbonImmutable $until): void
    {
        $this->booking->awaitPayment(Appointment::query()->findOrFail($appointmentId), $clientId, $until);
    }

    public function confirmPaid(string $appointmentId): bool
    {
        return $this->booking->confirmPaid(Appointment::query()->findOrFail($appointmentId));
    }

    public function releaseUnpaid(string $appointmentId): void
    {
        $this->booking->releaseUnpaid(Appointment::query()->findOrFail($appointmentId));
    }
}

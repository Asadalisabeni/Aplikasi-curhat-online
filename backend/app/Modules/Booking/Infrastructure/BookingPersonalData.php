<?php

declare(strict_types=1);

namespace App\Modules\Booking\Infrastructure;

use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Shared\Privacy\PersonalDataContributor;

/** Appointments are linked to payments and consultation records, so they are retained (DL-007). */
final class BookingPersonalData implements PersonalDataContributor
{
    public function __construct(private readonly ProfessionalDirectory $professionals) {}

    public function section(): string
    {
        return 'appointments';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        $rows = Appointment::query()->where('client_id', $userId)->orderBy('starts_at')->get();
        $names = $this->professionals->publicNames($rows->pluck('professional_id')->unique()->values()->all());

        return $rows->map(fn (Appointment $a) => [
            'id' => $a->id, 'professional' => $names[$a->professional_id] ?? null, 'method' => $a->method,
            'starts_at' => $a->starts_at->toIso8601String(), 'ends_at' => $a->ends_at->toIso8601String(),
            'status' => $a->status->value, 'price_minor' => $a->price_minor, 'currency' => $a->currency,
        ])->all();
    }

    public function deletionBlockers(string $userId): array
    {
        $open = Appointment::query()->where('client_id', $userId)
            ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::InProgress->value])->exists();

        return $open ? [__('identity.blocker_appointments')] : [];
    }

    public function erase(string $userId): void
    {
        // Free-text reasons the client typed when cancelling are not needed for the retained record.
        Appointment::query()->where('client_id', $userId)->where('cancelled_by', $userId)->update(['cancel_reason' => null]);
    }
}

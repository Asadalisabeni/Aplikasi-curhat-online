<?php

declare(strict_types=1);

namespace App\Modules\Booking\Contracts;

/** What other modules (Consultation) may read and change about appointments. */
interface AppointmentDirectory
{
    public function find(string $appointmentId): ?AppointmentSnapshot;

    /** Confirmed → in progress when the first participant joins. Repeat calls are no-ops. */
    public function markInProgress(string $appointmentId, string $actorId): void;

    /** $actorId is null for system actions (e.g. the session window elapsed). */

    /** Confirmed / in progress → completed when the session ends. Repeat calls are no-ops. */
    public function markCompleted(string $appointmentId, ?string $actorId, ?string $reason = null): void;
}

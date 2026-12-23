<?php

declare(strict_types=1);

namespace App\Modules\Booking\Contracts;

use Carbon\CarbonImmutable;

/** Booking state changes that other modules (Consultation, Payment) may trigger. */
interface AppointmentDirectory
{
    public function find(string $appointmentId): ?AppointmentSnapshot;

    /** Confirmed → in progress when the first participant joins. Repeat calls are no-ops. */
    public function markInProgress(string $appointmentId, string $actorId): void;

    /**
     * Confirmed / in progress → completed when the session ends. Repeat calls are no-ops.
     * $actorId is null for system actions (e.g. the session window elapsed).
     */
    public function markCompleted(string $appointmentId, ?string $actorId, ?string $reason = null): void;

    /** Held → pending payment while the client pays; the slot stays reserved until $until. */
    public function markPendingPayment(string $appointmentId, string $clientId, CarbonImmutable $until): void;

    /**
     * Held / pending payment → confirmed after a successful payment. Returns false when the appointment can no
     * longer be confirmed (expired, cancelled): the caller must then refund the payment.
     */
    public function confirmPaid(string $appointmentId): bool;

    /** Pending payment → expired when the payment session expired unpaid. */
    public function releaseUnpaid(string $appointmentId): void;
}

<?php

declare(strict_types=1);

namespace App\Modules\Booking\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Booking\Contracts\AppointmentCancelled;
use App\Modules\Booking\Contracts\AppointmentCompleted;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Domain\CancelledBy;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Scheduling\Contracts\SlotFinder;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled booking: reserve (hold) a slot, cancel a hold, expire stale holds.
 * Confirmation happens when payment succeeds (Payment module, through AppointmentDirectory::confirmPaid).
 *
 * Double booking is prevented three ways: slot validation, an in-transaction overlap check under a
 * per-professional lock, and (PostgreSQL) exclusion constraints that the database enforces itself.
 */
final class AppointmentBooking
{
    public const MAX_ACTIVE_HOLDS = 3;

    public function __construct(
        private readonly ProfessionalDirectory $professionals,
        private readonly UserDirectory $users,
        private readonly SlotFinder $slots,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
    ) {}

    public function hold(string $clientId, string $professionalId, string $offeringId, CarbonImmutable $startsAt): Appointment
    {
        $client = $this->users->find($clientId);
        if ($client === null || ! $client->isActive) {
            throw new DomainProblem('forbidden', __('problems.forbidden'), 403);
        }

        // Critical test #3: unverified / suspended / closed professionals are not bookable.
        $offering = $this->professionals->bookableOffering($professionalId, $offeringId)
            ?? throw new DomainProblem('professional-unavailable', __('booking.professional_unavailable'), 409);

        if ($offering->professionalUserId === $clientId) {
            throw new DomainProblem('self-booking', __('booking.self_booking'), 422);
        }
        // MVP: the professional must be licensed in the client's country (jurisdiction).
        if ($offering->countryCode !== $client->countryCode) {
            throw new DomainProblem('jurisdiction-mismatch', __('booking.jurisdiction_mismatch'), 422);
        }

        $startsAt = $startsAt->utc()->startOfMinute();
        if (! $this->slots->isBookable($professionalId, $offering->timezone, $offering->durationMin, $startsAt)) {
            throw new DomainProblem('slot-unavailable', __('booking.slot_unavailable'), 409);
        }
        $endsAt = $startsAt->addMinutes($offering->durationMin);
        $holdMinutes = (int) $this->settings->get('booking.hold_minutes', $client->countryCode, 10);

        try {
            return DB::transaction(function () use ($clientId, $offering, $startsAt, $endsAt, $holdMinutes): Appointment {
                $this->lock($offering->professionalId);
                $this->lock($clientId);
                $this->expireStaleHolds(fn ($q) => $q->where(fn ($w) => $w->where('professional_id', $offering->professionalId)->orWhere('client_id', $clientId)));

                $activeHolds = Appointment::query()->where('client_id', $clientId)->where('status', AppointmentStatus::Held->value)->count();
                if ($activeHolds >= self::MAX_ACTIVE_HOLDS) {
                    throw new DomainProblem('too-many-holds', __('booking.too_many_holds'), 409);
                }

                $overlap = Appointment::query()
                    ->whereIn('status', AppointmentStatus::BLOCKING)
                    ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)
                    ->where(fn ($q) => $q->where('professional_id', $offering->professionalId)->orWhere('client_id', $clientId))
                    ->first();
                if ($overlap !== null) {
                    throw $overlap->client_id === $clientId && $overlap->professional_id !== $offering->professionalId
                        ? new DomainProblem('client-overlap', __('booking.client_overlap'), 409)
                        : new DomainProblem('slot-unavailable', __('booking.slot_unavailable'), 409);
                }

                $appointment = Appointment::query()->create([
                    'client_id' => $clientId,
                    'professional_id' => $offering->professionalId,
                    'service_offering_id' => $offering->offeringId,
                    'type' => 'scheduled',
                    'method' => $offering->method,
                    'duration_min' => $offering->durationMin,
                    'price_minor' => $offering->priceMinor,
                    'currency' => $offering->currency,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'status' => AppointmentStatus::Held,
                    'hold_expires_at' => now()->addMinutes($holdMinutes),
                ]);
                $this->recordChange($appointment, null, AppointmentStatus::Held, $clientId, null);
                $this->audit->record('appointment.held', $clientId, 'appointment', $appointment->id, [
                    'professional_id' => $offering->professionalId,
                    'starts_at' => $startsAt->toIso8601String(),
                    'price_minor' => $offering->priceMinor,
                    'currency' => $offering->currency,
                ]);

                return $appointment;
            });
        } catch (QueryException $e) {
            // 23P01 = exclusion_violation: a concurrent request won the race for this slot.
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new DomainProblem('slot-unavailable', __('booking.slot_unavailable'), 409);
            }
            throw $e;
        }
    }

    /**
     * Cancels a reservation. Unpaid ones (held, pending payment) are simply released. A confirmed (paid)
     * appointment can be cancelled until it starts; AppointmentCancelled is dispatched in the same transaction
     * so the refund policy is applied atomically (DL-005).
     */
    public function cancel(Appointment $appointment, string $actorId, ?string $reason, CancelledBy $by = CancelledBy::Client): Appointment
    {
        return DB::transaction(function () use ($appointment, $actorId, $reason, $by): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $from = $locked->status;
            $paid = $from === AppointmentStatus::Confirmed;
            $unpaid = in_array($from, [AppointmentStatus::Held, AppointmentStatus::PendingPayment], true);
            if (! $unpaid && ! ($paid && $locked->starts_at->isFuture())) {
                throw new DomainProblem('cannot-cancel', __('booking.cannot_cancel'), 409);
            }
            $before = $locked->toSnapshot();

            $locked->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actorId,
                'cancel_reason' => $reason,
                'hold_expires_at' => null,
            ])->save();
            $this->recordChange($locked, $from, AppointmentStatus::Cancelled, $actorId, $reason);
            $this->audit->record('appointment.cancelled', $actorId, 'appointment', $locked->id, ['from' => $from->value, 'by' => $by->value]);

            if ($paid) {
                $this->notifyParticipants($locked, 'appointment.cancelled');
                event(new AppointmentCancelled($before, $by, $actorId, $reason));
            }

            return $locked;
        });
    }

    /**
     * Moves a confirmed (paid) appointment to another free slot of the same professional and service, at the
     * same price (5.5). Allowed for the client or the professional, at most booking.reschedule_max times and
     * no later than booking.reschedule_min_hours before the current start. Payment and ledger are untouched.
     */
    public function reschedule(Appointment $appointment, string $actorId, CarbonImmutable $newStart, ?string $reason): Appointment
    {
        $country = $this->users->find($appointment->client_id)?->countryCode;
        $minHours = (int) $this->settings->get('booking.reschedule_min_hours', $country, 24);
        $max = (int) $this->settings->get('booking.reschedule_max', $country, 1);
        $offering = $this->professionals->bookableOffering($appointment->professional_id, $appointment->service_offering_id)
            ?? throw new DomainProblem('professional-unavailable', __('booking.professional_unavailable'), 409);
        $newStart = $newStart->utc()->startOfMinute();
        $newEnd = $newStart->addMinutes($appointment->duration_min);

        try {
            return DB::transaction(function () use ($appointment, $actorId, $newStart, $newEnd, $reason, $minHours, $max, $offering): Appointment {
                $this->lock($appointment->professional_id);
                $this->lock($appointment->client_id);
                $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
                if ($locked->status !== AppointmentStatus::Confirmed) {
                    throw new DomainProblem('cannot-reschedule', __('booking.cannot_reschedule'), 409);
                }
                if ($locked->starts_at->lt(now()->addHours($minHours))) {
                    throw new DomainProblem('reschedule-too-late', __('booking.reschedule_too_late', ['hours' => $minHours]), 409);
                }
                if ($locked->reschedule_count >= $max) {
                    throw new DomainProblem('reschedule-limit', __('booking.reschedule_limit'), 409);
                }
                if ($newStart->equalTo($locked->starts_at) || ! $this->slots->isBookable($locked->professional_id, $offering->timezone, $locked->duration_min, $newStart)) {
                    throw new DomainProblem('slot-unavailable', __('booking.slot_unavailable'), 409);
                }
                $overlap = Appointment::query()->whereKeyNot($locked->id)
                    ->whereIn('status', AppointmentStatus::BLOCKING)
                    ->where('starts_at', '<', $newEnd)->where('ends_at', '>', $newStart)
                    ->where(fn ($q) => $q->where('professional_id', $locked->professional_id)->orWhere('client_id', $locked->client_id))
                    ->exists();
                if ($overlap) {
                    throw new DomainProblem('slot-unavailable', __('booking.slot_unavailable'), 409);
                }
                $old = $locked->starts_at->toIso8601String();
                $locked->forceFill(['starts_at' => $newStart, 'ends_at' => $newEnd, 'reschedule_count' => $locked->reschedule_count + 1])->save();
                $this->recordChange($locked, AppointmentStatus::Confirmed, AppointmentStatus::Confirmed, $actorId, $reason ?? 'rescheduled');
                $this->audit->record('appointment.rescheduled', $actorId, 'appointment', $locked->id, ['from' => $old, 'to' => $newStart->toIso8601String()]);
                $this->notifyParticipants($locked, 'appointment.rescheduled');

                return $locked;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new DomainProblem('slot-unavailable', __('booking.slot_unavailable'), 409);
            }
            throw $e;
        }
    }

    /** Held → pending payment; the reservation is extended until the payment session expires. */
    public function awaitPayment(Appointment $appointment, string $clientId, CarbonImmutable $until): Appointment
    {
        return DB::transaction(function () use ($appointment, $clientId, $until): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($locked->client_id !== $clientId) {
                throw new DomainProblem('not-found', __('problems.not_found'), 404);
            }
            if (! in_array($locked->status, [AppointmentStatus::Held, AppointmentStatus::PendingPayment], true)
                || $locked->hold_expires_at === null || $locked->hold_expires_at->isPast()) {
                throw new DomainProblem('hold-expired', __('booking.hold_expired'), 409);
            }
            $from = $locked->status;
            $locked->forceFill(['status' => AppointmentStatus::PendingPayment, 'hold_expires_at' => $until])->save();
            if ($from !== AppointmentStatus::PendingPayment) {
                $this->recordChange($locked, $from, AppointmentStatus::PendingPayment, $clientId, null);
                $this->audit->record('appointment.pending_payment', $clientId, 'appointment', $locked->id);
            }

            return $locked;
        });
    }

    /** Payment succeeded. False when the slot was already released (the payment must then be refunded). */
    public function confirmPaid(Appointment $appointment): bool
    {
        return DB::transaction(function () use ($appointment): bool {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if (in_array($locked->status, [AppointmentStatus::Confirmed, AppointmentStatus::InProgress, AppointmentStatus::Completed], true)) {
                return true;
            }
            if (! in_array($locked->status, [AppointmentStatus::Held, AppointmentStatus::PendingPayment], true)) {
                return false;
            }
            $from = $locked->status;
            $locked->forceFill(['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => null])->save();
            $this->recordChange($locked, $from, AppointmentStatus::Confirmed, null, 'paid');
            $this->audit->record('appointment.confirmed', null, 'appointment', $locked->id, ['from' => $from->value]);
            $this->notifyParticipants($locked, 'appointment.confirmed');

            return true;
        });
    }

    public function releaseUnpaid(Appointment $appointment): void
    {
        DB::transaction(function () use ($appointment): void {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($locked->status !== AppointmentStatus::PendingPayment) {
                return;
            }
            $locked->forceFill(['status' => AppointmentStatus::Expired, 'hold_expires_at' => null])->save();
            $this->recordChange($locked, AppointmentStatus::PendingPayment, AppointmentStatus::Expired, null, 'payment expired');
            $this->audit->record('appointment.expired', null, 'appointment', $locked->id);
        });
    }

    /** Releases holds whose payment window passed. Run every minute by the scheduler. */
    public function expireStaleHolds(?\Closure $scope = null): int
    {
        $query = Appointment::query()
            ->whereIn('status', [AppointmentStatus::Held->value, AppointmentStatus::PendingPayment->value])
            ->where('hold_expires_at', '<', now());
        if ($scope !== null) {
            $scope($query);
        }

        $count = 0;
        foreach ($query->get() as $appointment) {
            $from = $appointment->status;
            $appointment->forceFill(['status' => AppointmentStatus::Expired])->save();
            $this->recordChange($appointment, $from, AppointmentStatus::Expired, null, 'hold expired');
            $this->audit->record('appointment.expired', null, 'appointment', $appointment->id);
            $count++;
        }

        return $count;
    }

    /** Testing aid before payments exist (DL-004). Callers must check the environment. */
    public function confirmForTesting(Appointment $appointment): Appointment
    {
        if (! in_array($appointment->status, [AppointmentStatus::Held, AppointmentStatus::PendingPayment], true)) {
            throw new DomainProblem('invalid-transition', __('booking.invalid_transition'), 409);
        }

        return DB::transaction(function () use ($appointment): Appointment {
            $from = $appointment->status;
            $appointment->forceFill(['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => null])->save();
            $this->recordChange($appointment, $from, AppointmentStatus::Confirmed, null, 'confirmed_for_testing');
            $this->audit->record('appointment.confirmed_for_testing', null, 'appointment', $appointment->id, ['from' => $from->value]);

            return $appointment;
        });
    }

    /** First participant joined the consultation. */
    public function start(Appointment $appointment, string $actorId): Appointment
    {
        return $this->move($appointment, [AppointmentStatus::Confirmed], AppointmentStatus::InProgress, $actorId, null, 'appointment.started');
    }

    public function complete(Appointment $appointment, ?string $actorId, ?string $reason): Appointment
    {
        return $this->move($appointment, [AppointmentStatus::Confirmed, AppointmentStatus::InProgress], AppointmentStatus::Completed, $actorId, $reason, 'appointment.completed');
    }

    /** @param  list<AppointmentStatus>  $from */
    private function move(Appointment $appointment, array $from, AppointmentStatus $to, ?string $actorId, ?string $reason, string $auditAction): Appointment
    {
        return DB::transaction(function () use ($appointment, $from, $to, $actorId, $reason, $auditAction): Appointment {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if ($locked->status === $to) {
                return $locked;
            }
            if (! in_array($locked->status, $from, true)) {
                throw new DomainProblem('invalid-transition', __('booking.invalid_transition'), 409);
            }
            $previous = $locked->status;
            $locked->forceFill(['status' => $to])->save();
            $this->recordChange($locked, $previous, $to, $actorId, $reason);
            $this->audit->record($auditAction, $actorId, 'appointment', $locked->id, ['from' => $previous->value]);
            if ($to === AppointmentStatus::Completed) {
                event(new AppointmentCompleted($locked->toSnapshot(), $reason));
                $this->notifier->notify($locked->client_id, 'review.invite', 'appointment:'.$locked->id.':review.invite', [], ['appointment_id' => $locked->id]);
            }

            return $locked;
        });
    }

    /**
     * Tells both the client and the professional. The dedupe key includes the start time, so a reschedule
     * to a new time notifies again while a repeated call does not.
     */
    public function notifyParticipants(Appointment $a, string $type): void
    {
        $key = 'appointment:'.$a->id.':'.$type.':'.$a->starts_at->timestamp;
        $params = ['starts_at' => $a->starts_at->toIso8601String()];
        $this->notifier->notify($a->client_id, $type, $key, $params, ['appointment_id' => $a->id]);
        $proUserId = $this->professionals->find($a->professional_id)?->userId;
        if ($proUserId !== null) {
            $this->notifier->notify($proUserId, $type, $key, $params, ['appointment_id' => $a->id]);
        }
    }

    private function recordChange(Appointment $a, ?AppointmentStatus $from, AppointmentStatus $to, ?string $actorId, ?string $reason): void
    {
        $a->history()->create(['from_status' => $from?->value, 'to_status' => $to->value, 'actor_id' => $actorId, 'reason' => $reason]);
    }

    /** Serialises bookings per professional/client inside the transaction (PostgreSQL). */
    private function lock(string $id): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['booking:'.$id]);
        }
    }
}

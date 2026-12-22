<?php

declare(strict_types=1);

namespace App\Modules\Booking\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Scheduling\Contracts\SlotFinder;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled booking: reserve (hold) a slot, cancel a hold, expire stale holds.
 * Confirmation happens when payment succeeds (Phase 6).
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

    public function cancel(Appointment $appointment, string $actorId, ?string $reason): Appointment
    {
        // Phase 4 scope: only unpaid reservations. Cancellation of paid sessions (refund policy) is Phase 6.
        if (! in_array($appointment->status, [AppointmentStatus::Held, AppointmentStatus::PendingPayment], true)) {
            throw new DomainProblem('cannot-cancel', __('booking.cannot_cancel'), 409);
        }

        return DB::transaction(function () use ($appointment, $actorId, $reason): Appointment {
            $from = $appointment->status;
            $appointment->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actorId,
                'cancel_reason' => $reason,
            ])->save();
            $this->recordChange($appointment, $from, AppointmentStatus::Cancelled, $actorId, $reason);
            $this->audit->record('appointment.cancelled', $actorId, 'appointment', $appointment->id, ['from' => $from->value]);

            return $appointment;
        });
    }

    /** Releases holds whose payment window passed. Run every minute by the scheduler. */
    public function expireStaleHolds(?\Closure $scope = null): int
    {
        $query = Appointment::query()->where('status', AppointmentStatus::Held->value)->where('hold_expires_at', '<', now());
        if ($scope !== null) {
            $scope($query);
        }

        $count = 0;
        foreach ($query->get() as $appointment) {
            $appointment->forceFill(['status' => AppointmentStatus::Expired])->save();
            $this->recordChange($appointment, AppointmentStatus::Held, AppointmentStatus::Expired, null, 'hold expired');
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

            return $locked;
        });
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

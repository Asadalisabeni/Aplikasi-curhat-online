<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Consultation\Domain\EndReason;
use App\Modules\Consultation\Domain\ParticipantRole;
use App\Modules\Consultation\Domain\SessionStatus;
use App\Modules\Consultation\Events\SessionEnded;
use App\Modules\Consultation\Infrastructure\Rtc\RtcGrant;
use App\Modules\Consultation\Infrastructure\Rtc\RtcProvider;
use App\Modules\Consultation\Models\ConnectionEvent;
use App\Modules\Consultation\Models\ConsultationSession;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConsultationRoom
{
    public function __construct(
        private readonly AppointmentDirectory $appointments,
        private readonly UserDirectory $users,
        private readonly RtcProvider $rtc,
        private readonly AuditLogger $audit,
    ) {}

    public function session(Participation $p): ?ConsultationSession
    {
        return ConsultationSession::query()->where('appointment_id', $p->appointment->id)->first();
    }

    /**
     * Opens (or re-enters) the session. Voice/video sessions get a short-lived room token.
     *
     * @return array{0: ConsultationSession, 1: RtcGrant|null}
     */
    public function join(Participation $p): array
    {
        $status = $p->appointment->status;
        if ($status === AppointmentStatus::Completed) {
            throw new DomainProblem('consultation-ended', __('consultation.ended'), 409);
        }
        if (! in_array($status, [AppointmentStatus::Confirmed, AppointmentStatus::InProgress], true)) {
            throw new DomainProblem('not-confirmed', __('consultation.not_confirmed'), 409);
        }
        if (! $p->windowIsOpen()) {
            throw new DomainProblem('outside-window', __('consultation.outside_window', [
                'time' => $p->opensAt->toIso8601String(),
            ]), 409);
        }
        $needsRtc = in_array($p->appointment->method, ['voice', 'video'], true);
        if ($needsRtc && ! $this->rtc->isConfigured()) {
            throw new DomainProblem('rtc-unavailable', __('consultation.rtc_unavailable'), 503);
        }

        $session = $this->openSession($p);
        if (! $session->isOpen()) {
            throw new DomainProblem('consultation-ended', __('consultation.ended'), 409);
        }

        $this->appointments->markInProgress($p->appointment->id, $p->userId);
        ConnectionEvent::query()->create([
            'session_id' => $session->id,
            'participant_role' => $p->role->value,
            'event' => 'joined',
            'source' => 'app',
            'occurred_at' => now(),
        ]);
        $this->audit->record('consultation.joined', $p->userId, 'consultation_session', $session->id, ['role' => $p->role->value]);

        $grant = $needsRtc ? $this->rtc->grant(
            $session->room_name,
            $p->role,
            $this->displayName($p),
            $p->appointment->method === 'video',
            $p->closesAt,
        ) : null;

        return [$session, $grant];
    }

    /** Only the professional ends a session (SAF-11 covers ending because of abuse). */
    public function end(Participation $p, EndReason $reason): ConsultationSession
    {
        if ($p->role !== ParticipantRole::Professional) {
            throw new DomainProblem('only-professional', __('consultation.only_professional'), 403);
        }
        $session = $this->session($p) ?? throw new DomainProblem('not-started', __('consultation.not_started'), 409);

        $ended = $this->close($session, $reason, $p->userId);
        $this->appointments->markCompleted($p->appointment->id, $p->userId, $reason->value);

        return $ended;
    }

    /** Scheduler: sessions still open after their window are closed and the appointment completed. */
    public function closeElapsed(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $closed = 0;
        ConsultationSession::query()->where('status', SessionStatus::Open->value)
            ->where('started_at', '<', $now->subMinutes(30))
            ->orderBy('started_at')->limit(500)->get()
            ->each(function (ConsultationSession $s) use ($now, &$closed): void {
                $appointment = $this->appointments->find($s->appointment_id);
                if ($appointment === null || $appointment->endsAt->addMinutes(15)->greaterThan($now)) {
                    return;
                }
                $this->close($s, EndReason::TimeElapsed, null);
                $this->appointments->markCompleted($appointment->id, null, EndReason::TimeElapsed->value);
                $closed++;
            });

        return $closed;
    }

    private function close(ConsultationSession $session, EndReason $reason, ?string $actorId): ConsultationSession
    {
        return DB::transaction(function () use ($session, $reason, $actorId): ConsultationSession {
            $locked = ConsultationSession::query()->lockForUpdate()->findOrFail($session->id);
            if (! $locked->isOpen()) {
                return $locked;
            }
            $locked->forceFill([
                'status' => SessionStatus::Ended,
                'ended_at' => now(),
                'ended_by' => $actorId,
                'end_reason' => $reason,
            ])->save();
            $this->audit->record('consultation.ended', $actorId, 'consultation_session', $locked->id, ['reason' => $reason->value]);
            event(new SessionEnded($locked->id));

            return $locked;
        });
    }

    private function openSession(Participation $p): ConsultationSession
    {
        $existing = $this->session($p);
        if ($existing !== null) {
            return $existing;
        }
        try {
            return DB::transaction(fn () => ConsultationSession::query()->create([
                'appointment_id' => $p->appointment->id,
                'room_name' => 'c-'.str_replace('-', '', (string) Str::uuid()),
                'status' => SessionStatus::Open,
                'started_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // The other participant opened it at the same moment.
            return $this->session($p) ?? throw new DomainProblem('conflict', __('problems.http_error'), 409);
        }
    }

    private function displayName(Participation $p): string
    {
        return $p->role === ParticipantRole::Client
            ? ($this->users->find($p->userId)->displayName ?? __('consultation.client'))
            : __('consultation.professional');
    }
}

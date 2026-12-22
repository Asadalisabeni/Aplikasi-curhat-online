<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Http\Controllers;

use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Consultation\Application\ConsultationAccess;
use App\Modules\Consultation\Application\ConsultationRoom;
use App\Modules\Consultation\Application\Participation;
use App\Modules\Consultation\Domain\EndReason;
use App\Modules\Consultation\Domain\ParticipantRole;
use App\Modules\Consultation\Infrastructure\Rtc\RtcGrant;
use App\Modules\Consultation\Models\ConsultationSession;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ConsultationController
{
    public function __construct(
        private readonly ConsultationAccess $access,
        private readonly ConsultationRoom $room,
        private readonly UserDirectory $users,
        private readonly ProfessionalDirectory $professionals,
    ) {}

    /** Session state for a participant: when it can be joined, and whether it has ended. */
    public function show(Request $request, string $appointmentId): JsonResponse
    {
        $p = $this->access->participation($appointmentId, (string) $request->user()?->getAuthIdentifier());

        return new JsonResponse(['data' => $this->state($p, $this->room->session($p))]);
    }

    /** Enter the session. Voice/video returns a room token valid until the session window closes. */
    public function join(Request $request, string $appointmentId): JsonResponse
    {
        $p = $this->access->participation($appointmentId, (string) $request->user()?->getAuthIdentifier());
        [$session, $grant] = $this->room->join($p);

        return new JsonResponse(['data' => $this->state($p, $session) + ['rtc' => $this->rtc($grant)]]);
    }

    public function end(Request $request, string $appointmentId): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', Rule::enum(EndReason::class)->except([EndReason::TimeElapsed])]]);
        $p = $this->access->participation($appointmentId, (string) $request->user()?->getAuthIdentifier());
        $session = $this->room->end($p, EndReason::from($data['reason'] ?? EndReason::Completed->value));

        return new JsonResponse(['data' => $this->state($p, $session)]);
    }

    /** @return array<string, mixed> */
    private function state(Participation $p, ?ConsultationSession $session): array
    {
        $a = $p->appointment;
        $ended = $session?->isOpen() === false || $a->status === AppointmentStatus::Completed;
        $confirmed = in_array($a->status, [AppointmentStatus::Confirmed, AppointmentStatus::InProgress], true);

        return [
            'appointment_id' => $a->id,
            'session_id' => $session?->id,
            'role' => $p->role->value,
            'method' => $a->method,
            'starts_at' => $a->startsAt->toIso8601String(),
            'ends_at' => $a->endsAt->toIso8601String(),
            'join_opens_at' => $p->opensAt->toIso8601String(),
            'join_closes_at' => $p->closesAt->toIso8601String(),
            'status' => match (true) {
                $ended => 'ended',
                ! $confirmed => 'not_confirmed',
                $session !== null && $p->windowIsOpen() => 'open',
                $p->windowIsOpen() => 'ready',
                default => 'upcoming',
            },
            'can_join' => ! $ended && $confirmed && $p->windowIsOpen(),
            'counterpart_name' => $p->role === ParticipantRole::Client
                ? $this->professionals->publicNames([$a->professionalId])[$a->professionalId] ?? null
                : $this->users->find($a->clientId)?->displayName,
            'ended_at' => $session?->ended_at?->toIso8601String(),
        ];
    }

    /** @return array<string, string>|null */
    private function rtc(?RtcGrant $grant): ?array
    {
        return $grant === null ? null : [
            'provider' => $grant->provider,
            'url' => $grant->url,
            'room' => $grant->room,
            'token' => $grant->token,
            'expires_at' => $grant->expiresAt->toIso8601String(),
        ];
    }
}

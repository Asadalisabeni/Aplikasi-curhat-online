<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Infrastructure;

use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Consultation\Contracts\SessionDirectory;
use App\Modules\Consultation\Contracts\SessionSnapshot;
use App\Modules\Consultation\Models\ConsultationSession;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use Carbon\CarbonImmutable;

final class EloquentSessionDirectory implements SessionDirectory
{
    public function __construct(
        private readonly AppointmentDirectory $appointments,
        private readonly ProfessionalDirectory $professionals,
    ) {}

    public function find(string $sessionId): ?SessionSnapshot
    {
        $s = ConsultationSession::query()->find($sessionId);
        $a = $s === null ? null : $this->appointments->find($s->appointment_id);
        $pro = $a === null ? null : $this->professionals->find($a->professionalId);
        if ($s === null || $a === null || $pro === null) {
            return null;
        }

        return new SessionSnapshot(
            id: $s->id,
            appointmentId: $a->id,
            clientId: $a->clientId,
            professionalId: $pro->id,
            professionalUserId: $pro->userId,
            isOpen: $s->isOpen(),
            startedAt: CarbonImmutable::instance($s->started_at),
            endedAt: $s->ended_at === null ? null : CarbonImmutable::instance($s->ended_at),
        );
    }
}

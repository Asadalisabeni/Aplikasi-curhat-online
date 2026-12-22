<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Application;

use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Consultation\Domain\ParticipantRole;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;

/**
 * Only the appointment's client and its professional are participants. Everyone else, staff
 * included, gets the same 404 as for an unknown id (no probing, no admin access to sessions).
 */
final class ConsultationAccess
{
    public function __construct(
        private readonly AppointmentDirectory $appointments,
        private readonly ProfessionalDirectory $professionals,
        private readonly Settings $settings,
    ) {}

    public function participation(string $appointmentId, string $userId): Participation
    {
        $appointment = $this->appointments->find($appointmentId);
        $professional = $appointment === null ? null : $this->professionals->find($appointment->professionalId);

        $role = match (true) {
            $appointment === null, $professional === null => null,
            $appointment->clientId === $userId => ParticipantRole::Client,
            $professional->userId === $userId => ParticipantRole::Professional,
            default => null,
        };
        if ($role === null || $appointment === null || $professional === null) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }

        $early = (int) $this->settings->get('consultation.join_early_minutes', $professional->countryCode, 10);
        $grace = (int) $this->settings->get('consultation.join_grace_minutes', $professional->countryCode, 15);

        return new Participation(
            userId: $userId,
            role: $role,
            appointment: $appointment,
            professional: $professional,
            opensAt: $appointment->startsAt->subMinutes($early),
            closesAt: $appointment->endsAt->addMinutes($grace),
        );
    }
}

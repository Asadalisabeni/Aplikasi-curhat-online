<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Application;

use App\Modules\Booking\Contracts\AppointmentSnapshot;
use App\Modules\Consultation\Domain\ParticipantRole;
use App\Modules\Professional\Contracts\ProfessionalSnapshot;
use Carbon\CarbonImmutable;

/** A signed-in user's place in one appointment's consultation. */
final readonly class Participation
{
    public function __construct(
        public string $userId,
        public ParticipantRole $role,
        public AppointmentSnapshot $appointment,
        public ProfessionalSnapshot $professional,
        public CarbonImmutable $opensAt,
        public CarbonImmutable $closesAt,
    ) {}

    public function windowIsOpen(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $now->greaterThanOrEqualTo($this->opensAt) && $now->lessThan($this->closesAt);
    }
}

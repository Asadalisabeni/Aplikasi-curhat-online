<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Contracts;

use Carbon\CarbonImmutable;

final readonly class SessionSnapshot
{
    public function __construct(
        public string $id,
        public string $appointmentId,
        public string $clientId,
        public string $professionalId,
        public string $professionalUserId,
        public bool $isOpen,
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $endedAt,
    ) {}

    public function isParticipant(string $userId): bool
    {
        return $userId === $this->clientId || $userId === $this->professionalUserId;
    }
}

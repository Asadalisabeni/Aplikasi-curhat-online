<?php

declare(strict_types=1);

namespace App\Modules\Professional\Contracts;

interface ProfessionalDirectory
{
    public function find(string $professionalId): ?ProfessionalSnapshot;

    public function findByUserId(string $userId): ?ProfessionalSnapshot;

    /** Null when the professional or offering cannot be booked (never reveals why to clients). */
    public function bookableOffering(string $professionalId, string $offeringId): ?BookableOffering;
}

<?php

declare(strict_types=1);

namespace App\Modules\Professional\Contracts;

interface ProfessionalDirectory
{
    public function find(string $professionalId): ?ProfessionalSnapshot;

    public function findByUserId(string $userId): ?ProfessionalSnapshot;

    /** Null when the professional or offering cannot be booked (never reveals why to clients). */
    /**
     * Public display names for the given professional ids (unknown ids are left out).
     *
     * @param  list<string>  $professionalIds
     * @return array<string, string>
     */
    public function publicNames(array $professionalIds): array;

    public function bookableOffering(string $professionalId, string $offeringId): ?BookableOffering;
}

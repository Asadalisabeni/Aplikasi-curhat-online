<?php

declare(strict_types=1);

namespace App\Modules\Review\Contracts;

interface ReviewStats
{
    /**
     * Published reviews only. Professionals without reviews get count 0 and a null average.
     *
     * @param  list<string>  $professionalIds
     * @return array<string, RatingSummary>
     */
    public function forProfessionals(array $professionalIds): array;
}

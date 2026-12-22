<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use Carbon\CarbonImmutable;

interface SlotFinder
{
    /**
     * Bookable start times (UTC) inside [from, to), honouring weekly rules, exceptions, busy time,
     * minimum notice and the booking horizon.
     *
     * @return list<CarbonImmutable>
     */
    public function slots(string $professionalId, string $timezone, int $durationMin, CarbonImmutable $from, CarbonImmutable $to): array;

    public function isBookable(string $professionalId, string $timezone, int $durationMin, CarbonImmutable $start): bool;
}

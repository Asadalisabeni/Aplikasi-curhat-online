<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use Carbon\CarbonImmutable;

/**
 * Time already taken for a professional (implemented by the Booking module).
 */
interface BusyTimeProvider
{
    /** @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> [start, end) in UTC */
    public function busyIntervals(string $professionalId, CarbonImmutable $from, CarbonImmutable $to): array;
}

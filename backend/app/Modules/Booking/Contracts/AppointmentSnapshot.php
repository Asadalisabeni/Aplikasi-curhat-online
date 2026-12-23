<?php

declare(strict_types=1);

namespace App\Modules\Booking\Contracts;

use App\Modules\Booking\Domain\AppointmentStatus;
use Carbon\CarbonImmutable;

final readonly class AppointmentSnapshot
{
    public function __construct(
        public string $id,
        public string $clientId,
        public string $professionalId,
        public string $method,
        public int $durationMin,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public AppointmentStatus $status,
        public int $priceMinor = 0,
        public string $currency = 'IDR',
    ) {}
}

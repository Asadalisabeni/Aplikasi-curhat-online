<?php

declare(strict_types=1);

namespace App\Modules\Booking\Contracts;

/** Dispatched inside the completing transaction. $reason is the session end reason (e.g. "safety"). */
final readonly class AppointmentCompleted
{
    public function __construct(public AppointmentSnapshot $appointment, public ?string $reason) {}
}

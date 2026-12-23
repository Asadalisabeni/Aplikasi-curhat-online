<?php

declare(strict_types=1);

namespace App\Modules\Booking\Contracts;

use App\Modules\Booking\Domain\CancelledBy;

/**
 * Dispatched inside the cancelling transaction for an appointment that was already confirmed (paid), so the
 * Payment module can apply the refund policy atomically with the cancellation.
 */
final readonly class AppointmentCancelled
{
    public function __construct(
        public AppointmentSnapshot $appointment,
        public CancelledBy $by,
        public ?string $actorId,
        public ?string $reason,
    ) {}
}

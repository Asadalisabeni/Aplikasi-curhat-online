<?php

declare(strict_types=1);

namespace App\Modules\Booking\Domain;

enum AppointmentStatus: string
{
    case Held = 'held';                     // slot reserved, awaiting checkout (Phase 6)
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case NoShow = 'no_show';

    /** Statuses that occupy time; must match the exclusion constraints in the migration. */
    public const BLOCKING = ['held', 'pending_payment', 'confirmed', 'in_progress'];

    public function blocksTime(): bool
    {
        return in_array($this->value, self::BLOCKING, true);
    }
}

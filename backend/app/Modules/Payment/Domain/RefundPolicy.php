<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

use App\Modules\Booking\Domain\CancelledBy;
use Carbon\CarbonImmutable;

/**
 * DL-005 / business-model §7 (assumption until approved by the PO and the Clinical Lead):
 * client cancels ≥ fullRefundHours before start → 100 %; later → latePercent; professional or platform → 100 %.
 */
final readonly class RefundPolicy
{
    public function __construct(private int $fullRefundHours, private int $latePercent) {}

    /** @return array{case: RefundCase, percent: int} */
    public function forCancellation(CancelledBy $by, CarbonImmutable $startsAt, CarbonImmutable $cancelledAt): array
    {
        return match ($by) {
            CancelledBy::Professional => ['case' => RefundCase::ProfessionalCancelled, 'percent' => 100],
            CancelledBy::Platform => ['case' => RefundCase::PlatformCancelled, 'percent' => 100],
            CancelledBy::Client => $cancelledAt->diffInMinutes($startsAt, false) >= $this->fullRefundHours * 60
                ? ['case' => RefundCase::ClientCancelledEarly, 'percent' => 100]
                : ['case' => RefundCase::ClientCancelledLate, 'percent' => max(0, min(100, $this->latePercent))],
        };
    }

    /** Refund amount for a percentage, rounded half up in minor units. */
    public static function amount(int $grossMinor, int $percent): int
    {
        return intdiv($grossMinor * $percent + 50, 100);
    }
}

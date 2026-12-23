<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

enum RefundCase: string
{
    case ClientCancelledEarly = 'client_cancelled_early';
    case ClientCancelledLate = 'client_cancelled_late';
    case ProfessionalCancelled = 'professional_cancelled';
    case PlatformCancelled = 'platform_cancelled';
    case LatePayment = 'late_payment';        // paid after the slot was released
    case DuplicatePayment = 'duplicate_payment';
    case Manual = 'manual';                    // finance decision: technical failure, no-show by professional, dispute
}

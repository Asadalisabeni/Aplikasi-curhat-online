<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

enum RefundStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case ManualRequired = 'manual_required';
    case CompletedManually = 'completed_manually';
}

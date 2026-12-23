<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

enum WithdrawalStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Completed = 'completed';
    case Rejected = 'rejected';
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

enum CommissionRuleStatus: string
{
    case Proposed = 'proposed';
    case Approved = 'approved';
    case Rejected = 'rejected';
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Domain;

enum TransactionStatus: string
{
    case Created = 'created';
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';
    case Failed = 'failed';
    case Duplicate = 'duplicate'; // captured although the order was already paid: refunded automatically
}

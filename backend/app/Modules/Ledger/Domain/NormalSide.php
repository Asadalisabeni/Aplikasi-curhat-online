<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Domain;

enum NormalSide: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}

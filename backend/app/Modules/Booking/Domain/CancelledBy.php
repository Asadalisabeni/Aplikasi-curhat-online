<?php

declare(strict_types=1);

namespace App\Modules\Booking\Domain;

enum CancelledBy: string
{
    case Client = 'client';
    case Professional = 'professional';
    case Platform = 'platform';
}

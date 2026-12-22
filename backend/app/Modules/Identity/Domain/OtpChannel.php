<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

enum OtpChannel: string
{
    case Email = 'email';
    case Sms = 'sms';
}

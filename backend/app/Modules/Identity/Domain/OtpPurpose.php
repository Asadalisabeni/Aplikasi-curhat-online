<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

enum OtpPurpose: string
{
    case EmailVerification = 'email_verification';
    case PhoneVerification = 'phone_verification';
    case PasswordReset = 'password_reset';
}

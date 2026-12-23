<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

enum UserStatus: string
{
    case PendingVerification = 'pending_verification';
    case Active = 'active';
    case Suspended = 'suspended';
    case Banned = 'banned';
    case PendingDeletion = 'pending_deletion';
    case Deleted = 'deleted'; // anonymised (DL-007); terminal
}

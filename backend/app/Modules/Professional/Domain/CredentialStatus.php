<?php

declare(strict_types=1);

namespace App\Modules\Professional\Domain;

enum CredentialStatus: string
{
    case Pending = 'pending';
    case Valid = 'valid';
    case Rejected = 'rejected';
}

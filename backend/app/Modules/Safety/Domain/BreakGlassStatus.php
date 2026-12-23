<?php

declare(strict_types=1);

namespace App\Modules\Safety\Domain;

enum BreakGlassStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revoked = 'revoked';
}

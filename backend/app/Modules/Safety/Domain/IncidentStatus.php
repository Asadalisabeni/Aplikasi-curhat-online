<?php

declare(strict_types=1);

namespace App\Modules\Safety\Domain;

enum IncidentStatus: string
{
    case Open = 'open';
    case InReview = 'in_review';
    case Closed = 'closed';
}

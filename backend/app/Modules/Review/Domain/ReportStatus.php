<?php

declare(strict_types=1);

namespace App\Modules\Review\Domain;

enum ReportStatus: string
{
    case Open = 'open';
    case Upheld = 'upheld';
    case Dismissed = 'dismissed';
}

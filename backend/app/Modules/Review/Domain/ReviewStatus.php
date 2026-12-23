<?php

declare(strict_types=1);

namespace App\Modules\Review\Domain;

enum ReviewStatus: string
{
    case Published = 'published';
    case Hidden = 'hidden';
}

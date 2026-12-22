<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Domain;

enum SessionStatus: string
{
    case Open = 'open';
    case Ended = 'ended';
}

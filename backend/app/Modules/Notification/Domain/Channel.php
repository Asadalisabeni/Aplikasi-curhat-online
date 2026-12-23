<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain;

enum Channel: string
{
    case InApp = 'in_app';
    case Email = 'email';
    case Push = 'push';
}

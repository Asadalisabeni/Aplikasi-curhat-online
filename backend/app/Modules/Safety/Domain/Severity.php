<?php

declare(strict_types=1);

namespace App\Modules\Safety\Domain;

enum Severity: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function urgent(): bool
    {
        return $this === self::High || $this === self::Critical;
    }
}

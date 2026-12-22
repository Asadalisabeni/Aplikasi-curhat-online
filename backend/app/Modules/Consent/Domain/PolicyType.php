<?php

declare(strict_types=1);

namespace App\Modules\Consent\Domain;

enum PolicyType: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
    /** Separate, explicit consent for processing health (mental health) data — UU PDP specific data. */
    case HealthData = 'health_data';
    case Marketing = 'marketing';

    public function isRequired(): bool
    {
        return $this !== self::Marketing;
    }
}

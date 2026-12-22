<?php

declare(strict_types=1);

namespace App\Modules\Safety\Domain;

enum IncidentKind: string
{
    case RiskToSelf = 'risk_to_self';
    case RiskToOthers = 'risk_to_others';
    case AbuseByClient = 'abuse_by_client';
    case AbuseByProfessional = 'abuse_by_professional';
    case Other = 'other';
}

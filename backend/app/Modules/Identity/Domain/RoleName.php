<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain;

enum RoleName: string
{
    case Client = 'client';
    case Professional = 'professional';
    case Guardian = 'guardian';
    case Admin = 'admin';
    case FinanceAdmin = 'finance_admin';
    case VerificationOfficer = 'verification_officer';
    case Moderator = 'moderator';
    case CustomerSupport = 'customer_support';
    case SuperAdmin = 'super_admin';
    case ClinicalSafetyOfficer = 'clinical_safety_officer';

    public function isStaff(): bool
    {
        return ! in_array($this, [self::Client, self::Professional, self::Guardian], true);
    }

    /** @return list<string> */
    public static function staffValues(): array
    {
        return array_values(array_map(
            fn (self $r) => $r->value,
            array_filter(self::cases(), fn (self $r) => $r->isStaff()),
        ));
    }
}

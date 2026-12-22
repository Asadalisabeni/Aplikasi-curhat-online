<?php

declare(strict_types=1);

namespace App\Modules\Professional\Domain;

enum CredentialType: string
{
    /** e.g. SIPP (psychologists) — required before submission. */
    case PracticeLicense = 'practice_license';
    case ProfessionalCertificate = 'professional_certificate';
    case Degree = 'degree';
}

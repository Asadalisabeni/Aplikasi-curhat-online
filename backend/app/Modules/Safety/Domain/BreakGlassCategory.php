<?php

declare(strict_types=1);

namespace App\Modules\Safety\Domain;

/** Why access is needed. "Curiosity" or quality review are deliberately not reasons. */
enum BreakGlassCategory: string
{
    case SafetyRisk = 'safety_risk';                 // credible risk to someone's life or safety
    case AbuseInvestigation = 'abuse_investigation'; // reported abuse or misconduct in the session
    case LegalRequest = 'legal_request';             // lawful order (verified by legal first)
    case DataSubjectRequest = 'data_subject_request'; // the user's own request (UU PDP)
}

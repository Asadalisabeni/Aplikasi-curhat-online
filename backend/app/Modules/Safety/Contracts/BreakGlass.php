<?php

declare(strict_types=1);

namespace App\Modules\Safety\Contracts;

/**
 * Checked by the modules that own clinical data (Consultation, Clinical) before they let a staff member read a
 * session they are not part of. Every successful check is audited by the implementation.
 */
interface BreakGlass
{
    /**
     * Throws a 404 DomainProblem unless $actorId holds an approved, unexpired grant for the session.
     * $what is a short label for the audit trail, e.g. "messages" or "clinical_notes".
     *
     * @return string the grant id
     */
    public function authorize(string $actorId, string $sessionId, string $what): string;
}

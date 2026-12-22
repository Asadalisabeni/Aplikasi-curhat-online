<?php

declare(strict_types=1);

namespace App\Modules\Audit\Contracts;

/**
 * Append-only audit trail. Callers must never pass secrets, message bodies or clinical content in $context.
 */
interface AuditLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?string $actorId = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        array $context = [],
    ): void;
}

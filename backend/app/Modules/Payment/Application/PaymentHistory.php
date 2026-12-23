<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Payment\Models\StatusChange;

/** Status history + audit trail for every money-related change (critical test #14). */
final class PaymentHistory
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $context identifiers and amounts only */
    public function record(string $subjectType, string $subjectId, ?string $from, string $to, ?string $actorId, string $action, array $context = [], ?string $reason = null): void
    {
        if ($from !== $to) {
            StatusChange::query()->create([
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'from_status' => $from,
                'to_status' => $to,
                'actor_id' => $actorId,
                'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            ]);
        }
        $this->audit->record($action, $actorId, $subjectType, $subjectId, $context + ['to' => $to]);
    }
}

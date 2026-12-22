<?php

declare(strict_types=1);

namespace App\Modules\Audit\Infrastructure;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/**
 * Writes audit entries linked by a SHA-256 hash chain so that tampering with any row is detectable.
 */
final class HashChainAuditLogger implements AuditLogger
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    public function record(
        string $action,
        ?string $actorId = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        array $context = [],
    ): void {
        DB::transaction(function () use ($action, $actorId, $subjectType, $subjectId, $context): void {
            if (DB::getDriverName() === 'pgsql') {
                // Serialise chain writers across connections.
                DB::select("SELECT pg_advisory_xact_lock(hashtext('audit_logs_chain'))");
            }

            $prev = AuditLog::query()->orderByDesc('id')->value('hash') ?? self::GENESIS;

            $row = [
                'actor_id' => $actorId,
                'action' => $action,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'context' => $context,
                'ip' => request()->ip(),
                'request_id' => Context::get('request_id'),
                'created_at' => Carbon::now()->toImmutable()->startOfSecond(),
            ];

            AuditLog::query()->create($row + [
                'prev_hash' => $prev,
                'hash' => self::hashFor($prev, $row),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function hashFor(string $prev, array $row): string
    {
        $canonical = json_encode([
            $row['actor_id'],
            $row['action'],
            $row['subject_type'],
            $row['subject_id'],
            self::sortRecursive($row['context']),
            $row['ip'],
            $row['request_id'],
            Carbon::parse($row['created_at'])->utc()->format('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $prev.'|'.$canonical);
    }

    /**
     * Returns the id of the first entry whose hash does not verify, or null when the chain is intact.
     */
    public static function verifyChain(): ?int
    {
        $prev = self::GENESIS;

        foreach (AuditLog::query()->orderBy('id')->lazyById(500) as $log) {
            $expected = self::hashFor($prev, [
                'actor_id' => $log->actor_id,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'context' => $log->context,
                'ip' => $log->ip,
                'request_id' => $log->request_id,
                'created_at' => $log->created_at,
            ]);

            if ($log->prev_hash !== $prev || ! hash_equals($expected, $log->hash)) {
                return $log->id;
            }

            $prev = $log->hash;
        }

        return null;
    }

    private static function sortRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sortRecursive(...), $value);
    }
}

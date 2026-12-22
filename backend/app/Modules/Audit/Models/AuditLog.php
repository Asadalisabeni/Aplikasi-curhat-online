<?php

declare(strict_types=1);

namespace App\Modules\Audit\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed> $context
 * @property string|null $ip
 * @property string|null $request_id
 * @property string $prev_hash
 * @property string $hash
 * @property Carbon $created_at
 */
final class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        // Application-level guard; PostgreSQL additionally enforces this with a trigger.
        self::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        self::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }
}

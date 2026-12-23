<?php

declare(strict_types=1);

namespace App\Modules\Safety\Models;

use App\Modules\Safety\Domain\BreakGlassCategory;
use App\Modules\Safety\Domain\BreakGlassStatus;
use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $session_id
 * @property string|null $incident_id
 * @property string $requested_by
 * @property BreakGlassCategory $category
 * @property string $reason
 * @property BreakGlassStatus $status
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $decision_note
 * @property Carbon|null $expires_at
 * @property string|null $revoked_by
 * @property Carbon|null $revoked_at
 * @property int $access_count
 * @property Carbon|null $last_accessed_at
 * @property Carbon $created_at
 */
final class BreakGlassGrant extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['reason'];

    protected function casts(): array
    {
        return [
            'category' => BreakGlassCategory::class,
            'status' => BreakGlassStatus::class,
            'reason' => EncryptedField::class.':clinical',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'access_count' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === BreakGlassStatus::Approved && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Break-glass grants are kept for the audit trail.'));
        self::updating(function (self $grant): void {
            foreach (['session_id', 'requested_by', 'category', 'reason', 'incident_id'] as $frozen) {
                if ($grant->isDirty($frozen)) {
                    throw new LogicException("Break-glass {$frozen} cannot change.");
                }
            }
        });
    }
}

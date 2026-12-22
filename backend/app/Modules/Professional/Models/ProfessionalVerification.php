<?php

declare(strict_types=1);

namespace App\Modules\Professional\Models;

use App\Modules\Professional\Domain\VerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only history of verification decisions.
 *
 * @property int $id
 * @property string $professional_id
 * @property VerificationStatus $status
 * @property string|null $reviewer_id
 * @property string|null $reason
 * @property Carbon $created_at
 */
final class ProfessionalVerification extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => VerificationStatus::class, 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Verification history is append-only.'));
        self::deleting(fn () => throw new LogicException('Verification history is append-only.'));
    }
}

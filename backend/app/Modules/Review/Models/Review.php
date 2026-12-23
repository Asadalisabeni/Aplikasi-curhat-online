<?php

declare(strict_types=1);

namespace App\Modules\Review\Models;

use App\Modules\Review\Domain\ReviewStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $appointment_id
 * @property string $client_id
 * @property string $professional_id
 * @property int $rating
 * @property string|null $comment
 * @property ReviewStatus $status
 * @property string|null $moderated_by
 * @property Carbon|null $moderated_at
 * @property string|null $moderation_reason
 * @property Carbon $created_at
 */
final class Review extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => ReviewStatus::class, 'rating' => 'integer', 'moderated_at' => 'datetime'];
    }

    /** @return HasMany<ReviewReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class);
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Reviews are hidden, never deleted.'));
        self::updating(function (self $review): void {
            foreach (['appointment_id', 'client_id', 'professional_id', 'rating', 'comment'] as $frozen) {
                if ($review->isDirty($frozen)) {
                    throw new LogicException("A review's {$frozen} cannot change.");
                }
            }
        });
    }
}

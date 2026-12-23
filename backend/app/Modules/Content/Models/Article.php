<?php

declare(strict_types=1);

namespace App\Modules\Content\Models;

use App\Modules\Content\Domain\ArticleStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property int $category_id
 * @property string $locale
 * @property string|null $country_code
 * @property string $slug
 * @property string $title
 * @property string $summary
 * @property string $body
 * @property ArticleStatus $status
 * @property string $author_id
 * @property string|null $reviewer_professional_id
 * @property string|null $reviewed_by
 * @property string|null $review_note
 * @property Carbon|null $reviewed_at
 * @property string|null $published_by
 * @property Carbon|null $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ContentCategory $category
 */
final class Article extends Model
{
    use HasUuids;

    public const TEXT_FIELDS = ['category_id', 'locale', 'country_code', 'slug', 'title', 'summary', 'body'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // Reviewed text cannot change; it must go back through review as a new draft.
        self::updating(function (Article $a): void {
            $original = ArticleStatus::from((string) $a->getRawOriginal('status'));
            if (! $original->isEditable() && $a->isDirty(self::TEXT_FIELDS)) {
                throw new LogicException('Reviewed article text is frozen.');
            }
        });
        self::deleting(fn () => throw new LogicException('Articles are archived, not deleted.'));
    }

    protected function casts(): array
    {
        return ['status' => ArticleStatus::class, 'reviewed_at' => 'datetime', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<ContentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ContentCategory::class);
    }
}

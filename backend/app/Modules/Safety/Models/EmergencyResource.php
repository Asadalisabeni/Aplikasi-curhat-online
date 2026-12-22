<?php

declare(strict_types=1);

namespace App\Modules\Safety\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $country_code
 * @property string $name
 * @property string $phone
 * @property string|null $description
 * @property string|null $hours
 * @property list<string> $languages
 * @property int $sort
 * @property bool $active
 * @property Carbon|null $verified_at
 * @property string|null $verified_by
 * @property Carbon|null $review_due_on
 */
final class EmergencyResource extends Model
{
    use HasUuids;

    /** SAF-02: every entry must be re-verified at least every 6 months. */
    public const REVIEW_MONTHS = 6;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'active' => 'boolean',
            'verified_at' => 'datetime',
            'review_due_on' => 'date',
        ];
    }

    /**
     * Active, verified and not past its review date. Anything else is hidden from users.
     *
     * @param  Builder<self>  $query
     */
    public function scopeShowable(Builder $query, string $countryCode): void
    {
        $query->where('country_code', $countryCode)->where('active', true)
            ->whereNotNull('verified_at')->whereDate('review_due_on', '>=', now()->toDateString())
            ->orderBy('sort')->orderBy('name');
    }

    /** Any edit voids the verification: a changed number must be checked again before it is shown. */
    protected static function booted(): void
    {
        self::updating(function (self $r): void {
            if ($r->isDirty(['name', 'phone', 'hours', 'country_code']) && ! $r->isDirty('verified_at')) {
                $r->verified_at = null;
                $r->verified_by = null;
                $r->review_due_on = null;
            }
        });
    }
}

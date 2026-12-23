<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property string $public_id
 * @property string $type
 * @property string $source_type
 * @property string $source_id
 * @property string $idempotency_key
 * @property string $currency
 * @property int|null $reverses_journal_id
 * @property string|null $posted_by
 * @property string|null $memo
 * @property Carbon $posted_at
 */
final class LedgerJournal extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    /** @return HasMany<LedgerEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'journal_id');
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Ledger journals are immutable.'));
        self::deleting(fn () => throw new LogicException('Ledger journals are immutable.'));
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $account_id
 * @property int $debit_minor
 * @property int $credit_minor
 * @property string $currency
 */
final class LedgerEntry extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['debit_minor' => 'integer', 'credit_minor' => 'integer'];
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Ledger entries are immutable.'));
        self::deleting(fn () => throw new LogicException('Ledger entries are immutable.'));
    }
}

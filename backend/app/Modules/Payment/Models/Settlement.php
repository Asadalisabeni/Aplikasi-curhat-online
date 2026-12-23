<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $reference
 * @property string $currency
 * @property int $gross_minor
 * @property int $fee_minor
 * @property Carbon $settled_on
 * @property string $recorded_by
 */
final class Settlement extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['gross_minor' => 'integer', 'fee_minor' => 'integer', 'settled_on' => 'date'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Recorded settlements are corrected with a new entry, not edited.'));
        self::deleting(fn () => throw new LogicException('Recorded settlements are never deleted.'));
    }
}

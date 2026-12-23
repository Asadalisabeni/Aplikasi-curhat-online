<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $currency
 * @property string $normal_side
 */
final class LedgerAccount extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}

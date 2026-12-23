<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $professional_id
 * @property string $bank_code
 * @property string $account_number
 * @property string $account_holder_name
 * @property string $account_last4
 * @property Carbon $changed_at
 */
final class PayoutAccount extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['account_number', 'account_holder_name'];

    protected function casts(): array
    {
        return [
            'account_number' => EncryptedField::class.':finance',
            'account_holder_name' => EncryptedField::class.':finance',
            'changed_at' => 'datetime',
        ];
    }
}

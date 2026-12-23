<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Domain\WithdrawalStatus;
use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $reference
 * @property string $professional_id
 * @property string $currency
 * @property int $amount_minor
 * @property int $fee_minor
 * @property WithdrawalStatus $status
 * @property string $bank_code
 * @property string $account_number
 * @property string $account_holder_name
 * @property string $account_last4
 * @property string $requested_by
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $completed_by
 * @property Carbon|null $completed_at
 * @property string|null $bank_reference
 * @property string|null $rejected_by
 * @property string|null $rejection_reason
 * @property Carbon $created_at
 */
final class WithdrawalRequest extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['account_number', 'account_holder_name'];

    protected function casts(): array
    {
        return [
            'status' => WithdrawalStatus::class,
            'amount_minor' => 'integer',
            'fee_minor' => 'integer',
            'account_number' => EncryptedField::class.':finance',
            'account_holder_name' => EncryptedField::class.':finance',
            'approved_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(function (self $w): void {
            if ($w->isDirty(['amount_minor', 'professional_id', 'account_number', 'bank_code'])) {
                throw new LogicException('A withdrawal request cannot change amount or destination.');
            }
        });
        self::deleting(fn () => throw new LogicException('Withdrawal requests are never deleted.'));
    }
}

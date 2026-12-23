<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Domain\RefundCase;
use App\Modules\Payment\Domain\RefundStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $reference
 * @property string $order_id
 * @property string $payment_transaction_id
 * @property string $currency
 * @property int $amount_minor
 * @property int $professional_part_minor
 * @property int $platform_part_minor
 * @property RefundCase $case
 * @property string|null $reason
 * @property RefundStatus $status
 * @property string|null $gateway_ref
 * @property string|null $failure_code
 * @property string|null $manual_reference
 * @property string|null $requested_by
 * @property string|null $completed_by
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 */
final class Refund extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'case' => RefundCase::class,
            'status' => RefundStatus::class,
            'amount_minor' => 'integer',
            'professional_part_minor' => 'integer',
            'platform_part_minor' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<PaymentTransaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [RefundStatus::Pending, RefundStatus::Processing, RefundStatus::Failed, RefundStatus::ManualRequired], true);
    }

    protected static function booted(): void
    {
        self::updating(function (self $r): void {
            foreach (['amount_minor', 'professional_part_minor', 'platform_part_minor', 'order_id'] as $frozen) {
                if ($r->isDirty($frozen)) {
                    throw new LogicException("Refund {$frozen} cannot change.");
                }
            }
        });
        self::deleting(fn () => throw new LogicException('Refunds are never deleted.'));
    }
}

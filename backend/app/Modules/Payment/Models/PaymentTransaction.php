<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Domain\TransactionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One payment attempt at the gateway.
 *
 * @property string $id
 * @property string $order_id
 * @property string $gateway
 * @property string|null $gateway_ref
 * @property string|null $gateway_payment_id
 * @property string|null $checkout_url
 * @property string $currency
 * @property int $amount_minor
 * @property TransactionStatus $status
 * @property Carbon|null $expires_at
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 */
final class PaymentTransaction extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => TransactionStatus::class,
            'amount_minor' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Payment transactions are never deleted.'));
    }
}

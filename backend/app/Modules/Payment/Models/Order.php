<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use App\Modules\Payment\Domain\OrderStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * What the client buys: an appointment at a price snapshot, with the commission fixed at checkout.
 *
 * @property string $id
 * @property string $reference
 * @property string $appointment_id
 * @property string $client_id
 * @property string $professional_id
 * @property string $currency
 * @property int $gross_minor
 * @property int $platform_fee_minor
 * @property int $professional_amount_minor
 * @property int $client_fee_minor
 * @property int $commission_bps
 * @property string|null $commission_rule_id
 * @property OrderStatus $status
 * @property int $refunded_minor
 * @property Carbon|null $paid_at
 * @property Carbon|null $service_completed_at
 * @property string|null $completion_reason
 * @property bool $review_required
 * @property Carbon|null $earnings_released_at
 * @property Carbon $created_at
 */
final class Order extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'gross_minor' => 'integer',
            'platform_fee_minor' => 'integer',
            'professional_amount_minor' => 'integer',
            'client_fee_minor' => 'integer',
            'commission_bps' => 'integer',
            'refunded_minor' => 'integer',
            'paid_at' => 'datetime',
            'service_completed_at' => 'datetime',
            'review_required' => 'boolean',
            'earnings_released_at' => 'datetime',
        ];
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function paidTransaction(): ?PaymentTransaction
    {
        return $this->transactions()->where('status', 'paid')->first();
    }

    protected static function booted(): void
    {
        self::updating(function (self $o): void {
            foreach (['gross_minor', 'platform_fee_minor', 'professional_amount_minor', 'commission_bps', 'currency', 'appointment_id'] as $frozen) {
                if ($o->isDirty($frozen)) {
                    throw new LogicException("Order {$frozen} is fixed at checkout.");
                }
            }
        });
        self::deleting(fn () => throw new LogicException('Orders are never deleted.'));
    }
}

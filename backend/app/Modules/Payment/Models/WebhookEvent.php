<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $gateway
 * @property string $event_key
 * @property string $event_type
 * @property Carbon|null $processed_at
 */
final class WebhookEvent extends Model
{
    public $timestamps = false;

    protected $table = 'payment_webhook_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'processed_at' => 'datetime'];
    }
}

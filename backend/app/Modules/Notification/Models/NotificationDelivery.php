<?php

declare(strict_types=1);

namespace App\Modules\Notification\Models;

use App\Modules\Notification\Domain\Channel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $dedupe_key
 * @property string $user_id
 * @property string $type
 * @property Channel $channel
 * @property string $status
 * @property string|null $detail
 * @property Carbon $created_at
 */
final class NotificationDelivery extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['channel' => Channel::class, 'created_at' => 'datetime'];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Notification\Models;

use App\Modules\Notification\Domain\Channel;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string $locale
 * @property Channel $channel
 * @property string $title
 * @property string $body
 * @property bool $active
 * @property string|null $updated_by
 */
final class NotificationTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['channel' => Channel::class, 'active' => 'boolean'];
    }
}

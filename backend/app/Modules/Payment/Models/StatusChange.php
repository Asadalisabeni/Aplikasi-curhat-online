<?php

declare(strict_types=1);

namespace App\Modules\Payment\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $actor_id
 * @property string|null $reason
 */
final class StatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'payment_status_history';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Status history is append-only.'));
        self::deleting(fn () => throw new LogicException('Status history is append-only.'));
    }
}

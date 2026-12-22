<?php

declare(strict_types=1);

namespace App\Modules\Booking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only status history.
 *
 * @property int $id
 * @property string $appointment_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $actor_id
 * @property string|null $reason
 * @property Carbon $created_at
 */
final class AppointmentStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'appointment_status_history';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Appointment history is append-only.'));
        self::deleting(fn () => throw new LogicException('Appointment history is append-only.'));
    }
}

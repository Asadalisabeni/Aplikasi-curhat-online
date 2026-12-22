<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Weekly working hours in the professional's local time zone.
 *
 * @property int $id
 * @property string $professional_id
 * @property int $weekday ISO-8601 (1 = Monday)
 * @property string $start_local HH:MM:SS
 * @property string $end_local HH:MM:SS
 */
final class AvailabilityRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}

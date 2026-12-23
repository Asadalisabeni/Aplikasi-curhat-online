<?php

declare(strict_types=1);

namespace App\Modules\Booking\Models;

use App\Modules\Booking\Contracts\AppointmentSnapshot;
use App\Modules\Booking\Domain\AppointmentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $client_id
 * @property string $professional_id
 * @property string $service_offering_id
 * @property string $type
 * @property string $method
 * @property int $duration_min
 * @property int $price_minor
 * @property string $currency
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property AppointmentStatus $status
 * @property Carbon|null $hold_expires_at
 * @property int $reschedule_count
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon $created_at
 */
final class Appointment extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => AppointmentStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'duration_min' => 'integer',
            'price_minor' => 'integer',
        ];
    }

    public function toSnapshot(): AppointmentSnapshot
    {
        return new AppointmentSnapshot(
            id: $this->id,
            clientId: $this->client_id,
            professionalId: $this->professional_id,
            method: $this->method,
            durationMin: $this->duration_min,
            startsAt: CarbonImmutable::instance($this->starts_at),
            endsAt: CarbonImmutable::instance($this->ends_at),
            status: $this->status,
            priceMinor: (int) $this->price_minor,
            currency: $this->currency,
        );
    }

    /** @return HasMany<AppointmentStatusChange, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(AppointmentStatusChange::class)->orderBy('id');
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Models;

use App\Modules\Consultation\Domain\EndReason;
use App\Modules\Consultation\Domain\SessionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $appointment_id
 * @property string $room_name
 * @property SessionStatus $status
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $ended_by
 * @property EndReason|null $end_reason
 */
final class ConsultationSession extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'end_reason' => EndReason::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** @return HasMany<ConsultationMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ConsultationMessage::class, 'session_id');
    }

    /** @return HasMany<ConnectionEvent, $this> */
    public function connectionEvents(): HasMany
    {
        return $this->hasMany(ConnectionEvent::class, 'session_id');
    }

    public function isOpen(): bool
    {
        return $this->status === SessionStatus::Open;
    }
}

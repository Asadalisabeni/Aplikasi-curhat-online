<?php

declare(strict_types=1);

namespace App\Modules\Booking\Http\Resources;

use App\Modules\Booking\Models\Appointment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Controllers put the professionals' public names in the request attribute
 * NAMES (resolved once per response through ProfessionalDirectory, no N+1).
 *
 * @mixin Appointment
 */
final class AppointmentResource extends JsonResource
{
    public const NAMES = 'booking.professional_names';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'professional_id' => $this->professional_id,
            'professional_name' => ((array) $request->attributes->get(self::NAMES, []))[$this->professional_id] ?? null,
            'offering_id' => $this->service_offering_id,
            'type' => $this->type,
            'method' => $this->method,
            'duration_min' => $this->duration_min,
            'price_minor' => $this->price_minor,
            'currency' => $this->currency,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'status' => $this->status->value,
            'hold_expires_at' => $this->hold_expires_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Booking\Http\Controllers;

use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProAppointmentController
{
    public function __construct(private readonly ProfessionalDirectory $professionals) {}

    /** The professional's upcoming schedule. Client identity is shared from Phase 5 (consultation). */
    public function __invoke(Request $request): JsonResponse
    {
        $pro = $this->professionals->findByUserId((string) $request->user()?->getAuthIdentifier())
            ?? throw new DomainProblem('not-a-professional', __('professional.not_a_professional'), 404);

        $items = Appointment::query()->where('professional_id', $pro->id)
            ->whereIn('status', AppointmentStatus::BLOCKING)->where('ends_at', '>', now())
            ->orderBy('starts_at')->limit(200)->get()
            ->map(fn (Appointment $a) => [
                'id' => $a->id,
                'method' => $a->method,
                'duration_min' => $a->duration_min,
                'starts_at' => $a->starts_at->toIso8601String(),
                'ends_at' => $a->ends_at->toIso8601String(),
                'status' => $a->status->value,
            ])->values();

        return new JsonResponse(['data' => $items]);
    }
}

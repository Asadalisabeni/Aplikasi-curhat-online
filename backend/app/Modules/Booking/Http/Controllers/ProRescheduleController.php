<?php

declare(strict_types=1);

namespace App\Modules\Booking\Http\Controllers;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProRescheduleController
{
    public function __construct(private readonly ProfessionalDirectory $professionals, private readonly AppointmentBooking $booking) {}

    /** The professional moves an upcoming paid appointment to another of their free slots; the client is notified. */
    public function __invoke(Request $request, string $appointmentId): JsonResponse
    {
        $data = $request->validate(['starts_at' => ['required', 'date'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);
        $userId = (string) $request->user()?->getAuthIdentifier();
        $pro = $this->professionals->findByUserId($userId);
        $appointment = $pro === null ? null
            : Appointment::query()->whereKey($appointmentId)->where('professional_id', $pro->id)->first();
        if ($appointment === null) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }

        $moved = $this->booking->reschedule($appointment, $userId, CarbonImmutable::parse($data['starts_at']), $data['reason']);

        return new JsonResponse(['data' => [
            'id' => $moved->id, 'status' => $moved->status->value,
            'starts_at' => $moved->starts_at->toIso8601String(), 'ends_at' => $moved->ends_at->toIso8601String(),
        ]]);
    }
}

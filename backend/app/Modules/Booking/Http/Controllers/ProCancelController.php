<?php

declare(strict_types=1);

namespace App\Modules\Booking\Http\Controllers;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Domain\CancelledBy;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProCancelController
{
    public function __construct(private readonly ProfessionalDirectory $professionals, private readonly AppointmentBooking $booking) {}

    /** The professional cancels an upcoming appointment; a paid one is refunded in full (DL-005). */
    public function __invoke(Request $request, string $appointmentId): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $userId = (string) $request->user()?->getAuthIdentifier();
        $pro = $this->professionals->findByUserId($userId);
        $appointment = $pro === null ? null
            : Appointment::query()->whereKey($appointmentId)->where('professional_id', $pro->id)->first();
        if ($appointment === null) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }

        $cancelled = $this->booking->cancel($appointment, $userId, $data['reason'], CancelledBy::Professional);

        return new JsonResponse(['data' => ['id' => $cancelled->id, 'status' => $cancelled->status->value]]);
    }
}

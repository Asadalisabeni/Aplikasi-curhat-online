<?php

declare(strict_types=1);

namespace App\Modules\Booking\Http\Controllers;

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Http\Resources\AppointmentResource;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class AppointmentController
{
    public function __construct(private readonly AppointmentBooking $booking, private readonly ProfessionalDirectory $professionals) {}

    /** The client's appointments. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['status' => ['sometimes', Rule::in(['upcoming', 'past', 'cancelled'])]]);
        $query = Appointment::query()->where('client_id', $request->user()?->getAuthIdentifier());

        match ($data['status'] ?? 'upcoming') {
            'past' => $query->where(fn ($q) => $q->where('ends_at', '<=', now())->orWhereIn('status', ['completed', 'no_show']))
                ->whereNotIn('status', ['cancelled', 'expired'])->orderByDesc('starts_at'),
            'cancelled' => $query->whereIn('status', ['cancelled', 'expired'])->orderByDesc('starts_at'),
            default => $query->whereIn('status', AppointmentStatus::BLOCKING)->where('ends_at', '>', now())->orderBy('starts_at'),
        };

        $page = $query->paginate(20);
        $this->withNames($request, $page->getCollection()->pluck('professional_id')->all());

        return AppointmentResource::collection($page);
    }

    public function show(Request $request, string $appointmentId): AppointmentResource
    {
        $appointment = $this->own($request, $appointmentId);
        $this->withNames($request, [$appointment->professional_id]);

        return AppointmentResource::make($appointment);
    }

    /** Reserve a slot. The hold expires after `booking.hold_minutes` unless paid (Phase 6). Requires Idempotency-Key. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'professional_id' => ['required', 'uuid'],
            'offering_id' => ['required', 'uuid'],
            'starts_at' => ['required', 'date'],
        ]);

        $appointment = $this->booking->hold(
            (string) $request->user()?->getAuthIdentifier(),
            $data['professional_id'],
            $data['offering_id'],
            CarbonImmutable::parse($data['starts_at']),
        );

        $this->withNames($request, [$appointment->professional_id]);

        return AppointmentResource::make($appointment)->response()->setStatusCode(201);
    }

    public function cancel(Request $request, string $appointmentId): AppointmentResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $appointment = $this->own($request, $appointmentId);

        $this->withNames($request, [$appointment->professional_id]);

        return AppointmentResource::make($this->booking->cancel($appointment, (string) $request->user()?->getAuthIdentifier(), $data['reason'] ?? null));
    }

    /** Move a paid appointment to another free slot of the same professional (once, at least 24 hours ahead by default). */
    public function reschedule(Request $request, string $appointmentId): AppointmentResource
    {
        $data = $request->validate(['starts_at' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:500']]);
        $appointment = $this->own($request, $appointmentId);
        $this->withNames($request, [$appointment->professional_id]);

        return AppointmentResource::make($this->booking->reschedule($appointment, (string) $request->user()?->getAuthIdentifier(), CarbonImmutable::parse($data['starts_at']), $data['reason'] ?? null));
    }

    /** @param  list<string>  $ids */
    private function withNames(Request $request, array $ids): void
    {
        $request->attributes->set(AppointmentResource::NAMES, $this->professionals->publicNames($ids));
    }

    /** Clients only ever see their own appointments (404 otherwise, never 403, to avoid id probing). */
    private function own(Request $request, string $appointmentId): Appointment
    {
        return Appointment::query()->where('client_id', $request->user()?->getAuthIdentifier())->findOrFail($appointmentId);
    }
}

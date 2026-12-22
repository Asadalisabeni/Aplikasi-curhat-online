<?php

declare(strict_types=1);

namespace App\Modules\Booking\Http\Controllers;

use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Scheduling\Contracts\SlotFinder;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AvailabilityQueryController
{
    public function __construct(private readonly ProfessionalDirectory $professionals, private readonly SlotFinder $slots) {}

    /** Bookable start times (UTC, ISO-8601) for one offering. Window is at most 31 days. */
    public function __invoke(Request $request, string $professionalId): JsonResponse
    {
        $data = $request->validate([
            'offering_id' => ['required', 'uuid'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
        ]);

        $offering = $this->professionals->bookableOffering($professionalId, $data['offering_id']);
        if ($offering === null) {
            return new JsonResponse(['data' => ['timezone' => null, 'slots' => []]]);
        }

        $slots = $this->slots->slots(
            $professionalId,
            $offering->timezone,
            $offering->durationMin,
            CarbonImmutable::parse($data['from']),
            CarbonImmutable::parse($data['to']),
        );

        return new JsonResponse(['data' => [
            'timezone' => $offering->timezone,
            'duration_min' => $offering->durationMin,
            'slots' => array_map(fn (CarbonImmutable $s) => $s->toIso8601ZuluString(), $slots),
        ]]);
    }
}

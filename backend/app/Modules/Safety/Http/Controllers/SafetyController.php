<?php

declare(strict_types=1);

namespace App\Modules\Safety\Http\Controllers;

use App\Modules\Safety\Application\SafetyReports;
use App\Modules\Safety\Domain\IncidentKind;
use App\Modules\Safety\Domain\Severity;
use App\Modules\Safety\Models\EmergencyResource;
use App\Modules\Settings\Contracts\FeatureFlags;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SafetyController
{
    public function __construct(private readonly SafetyReports $reports, private readonly FeatureFlags $flags) {}

    /**
     * Public, no login (SAF-03): verified emergency contacts for a country. Apps cache this for offline use.
     * `procedures_approved` is false until the Clinical Lead signs off (D-08); apps must then show only
     * the generic advice to contact local emergency services.
     */
    public function resources(Request $request): JsonResponse
    {
        $country = strtoupper((string) ($request->validate(['country' => ['sometimes', 'string', 'size:2']])['country'] ?? 'ID'));

        return new JsonResponse(['data' => [
            'country' => $country,
            'procedures_approved' => $this->flags->enabled('safety.procedures_approved', $country),
            'resources' => EmergencyResource::query()->showable($country)->get()->map(fn (EmergencyResource $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'phone' => $r->phone,
                'description' => $r->description,
                'hours' => $r->hours,
                'languages' => $r->languages,
                'verified_at' => $r->verified_at?->toIso8601String(),
            ])->values(),
        ]], 200, ['Cache-Control' => 'public, max-age=3600']);
    }

    public function raiseIncident(Request $request, string $sessionId): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(IncidentKind::class)],
            'severity' => ['required', Rule::enum(Severity::class)],
            'description' => ['required', 'string', 'max:5000'],
            'actions_taken' => ['nullable', 'string', 'max:5000'],
        ]);
        $incident = $this->reports->raiseByProfessional(
            $sessionId,
            (string) $request->user()?->getAuthIdentifier(),
            IncidentKind::from($data['kind']),
            Severity::from($data['severity']),
            $data['description'],
            $data['actions_taken'] ?? null,
        );

        return new JsonResponse(['data' => ['id' => $incident->id, 'status' => $incident->status->value]], 201);
    }

    public function report(Request $request, string $sessionId): JsonResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:5000'],
            'immediate_danger' => ['sometimes', 'boolean'],
        ]);
        $incident = $this->reports->reportByClient(
            $sessionId,
            (string) $request->user()?->getAuthIdentifier(),
            $data['description'],
            (bool) ($data['immediate_danger'] ?? false),
        );

        return new JsonResponse(['data' => ['id' => $incident->id, 'status' => $incident->status->value]], 201);
    }
}

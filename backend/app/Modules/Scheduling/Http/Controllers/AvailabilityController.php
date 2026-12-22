<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Http\Controllers;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Professional\Contracts\ProfessionalSnapshot;
use App\Modules\Scheduling\Models\AvailabilityException;
use App\Modules\Scheduling\Models\AvailabilityRule;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The professional's own weekly hours and blocked periods.
 */
final class AvailabilityController
{
    public const TIME = 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/';

    public function __construct(private readonly ProfessionalDirectory $professionals, private readonly AuditLogger $audit) {}

    public function rules(Request $request): JsonResponse
    {
        $pro = $this->professional($request);

        return $this->rulesResponse($pro);
    }

    /** Replace the weekly hours. Times are local to the professional's time zone, 15-minute grid. */
    public function replaceRules(Request $request): JsonResponse
    {
        $pro = $this->professional($request);
        $data = $request->validate([
            'rules' => ['present', 'array', 'max:28'],
            'rules.*.weekday' => ['required', 'integer', 'between:1,7'],
            'rules.*.start' => ['required', 'string', self::TIME],
            'rules.*.end' => ['required', 'string', self::TIME],
        ]);

        /** @var list<array{weekday: int, start: string, end: string}> $rules */
        $rules = $data['rules'];
        $this->assertNoOverlap($rules);

        DB::transaction(function () use ($pro, $rules): void {
            AvailabilityRule::query()->where('professional_id', $pro->id)->delete();
            foreach ($rules as $r) {
                AvailabilityRule::query()->create([
                    'professional_id' => $pro->id, 'weekday' => $r['weekday'],
                    'start_local' => $r['start'].':00', 'end_local' => $r['end'].':00',
                ]);
            }
            $this->audit->record('availability.rules_changed', $pro->userId, 'professional', $pro->id, ['rules' => $rules]);
        });

        return $this->rulesResponse($pro);
    }

    public function exceptions(Request $request): JsonResponse
    {
        $pro = $this->professional($request);

        return new JsonResponse(['data' => AvailabilityException::query()->where('professional_id', $pro->id)
            ->where('ends_at', '>', now())->orderBy('starts_at')->get()
            ->map(fn (AvailabilityException $e) => self::exception($e))->values()]);
    }

    /** Block a period (leave, holiday). Existing appointments are not affected. */
    public function addException(Request $request): JsonResponse
    {
        $pro = $this->professional($request);
        $data = $request->validate([
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at', 'before:+1 year'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        $e = AvailabilityException::query()->create([
            'professional_id' => $pro->id,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'reason' => $data['reason'] ?? null,
        ]);
        $this->audit->record('availability.exception_added', $pro->userId, 'professional', $pro->id, ['exception_id' => $e->id]);

        return new JsonResponse(['data' => self::exception($e)], 201);
    }

    public function removeException(Request $request, string $exceptionId): Response
    {
        $pro = $this->professional($request);
        AvailabilityException::query()->where('professional_id', $pro->id)->whereKey($exceptionId)->firstOrFail()->delete();
        $this->audit->record('availability.exception_removed', $pro->userId, 'professional', $pro->id, ['exception_id' => $exceptionId]);

        return response()->noContent();
    }

    private function professional(Request $request): ProfessionalSnapshot
    {
        return $this->professionals->findByUserId((string) $request->user()?->getAuthIdentifier())
            ?? throw new DomainProblem('not-a-professional', __('professional.not_a_professional'), 404);
    }

    private function rulesResponse(ProfessionalSnapshot $pro): JsonResponse
    {
        return new JsonResponse(['data' => [
            'timezone' => $pro->timezone,
            'rules' => AvailabilityRule::query()->where('professional_id', $pro->id)->orderBy('weekday')->orderBy('start_local')->get()
                ->map(fn (AvailabilityRule $r) => [
                    'weekday' => $r->weekday, 'start' => substr($r->start_local, 0, 5), 'end' => substr($r->end_local, 0, 5),
                ])->values(),
        ]]);
    }

    /** @param list<array{weekday: int, start: string, end: string}> $rules */
    private function assertNoOverlap(array $rules): void
    {
        $errors = [];
        foreach ($rules as $i => $r) {
            if ($r['end'] <= $r['start']) {
                $errors["rules.$i.end"] = [__('validation.after', ['attribute' => 'end', 'date' => 'start'])];
            }
            foreach ($rules as $j => $o) {
                if ($j > $i && $o['weekday'] === $r['weekday'] && $r['start'] < $o['end'] && $o['start'] < $r['end']) {
                    $errors["rules.$j"] = [__('scheduling.rules_overlap')];
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array<string, string|null> */
    private static function exception(AvailabilityException $e): array
    {
        return [
            'id' => $e->id,
            'starts_at' => $e->starts_at->toIso8601String(),
            'ends_at' => $e->ends_at->toIso8601String(),
            'reason' => $e->reason,
        ];
    }
}

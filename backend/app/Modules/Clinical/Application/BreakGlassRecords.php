<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Application;

use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\ConsultationSummary;
use App\Modules\Safety\Contracts\BreakGlass;
use Illuminate\Support\Collection;

/** Read-only clinical records for a staff member holding an approved break-glass grant (DL-006). */
final class BreakGlassRecords
{
    public function __construct(private readonly BreakGlass $breakGlass) {}

    /** @return array{notes: Collection<int, ClinicalNote>, summary: ConsultationSummary|null} */
    public function forSession(string $sessionId, string $actorId): array
    {
        $this->breakGlass->authorize($actorId, $sessionId, 'clinical_records');

        return [
            'notes' => ClinicalNote::query()->where('session_id', $sessionId)->orderBy('version')->get(),
            'summary' => ConsultationSummary::query()->where('session_id', $sessionId)->first(),
        ];
    }
}

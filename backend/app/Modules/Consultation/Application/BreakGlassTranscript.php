<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Application;

use App\Modules\Consultation\Models\ConsultationMessage;
use App\Modules\Safety\Contracts\BreakGlass;
use Illuminate\Support\Collection;

/** Read-only transcript for a staff member holding an approved break-glass grant (DL-006). */
final class BreakGlassTranscript
{
    public function __construct(private readonly BreakGlass $breakGlass) {}

    /** @return Collection<int, ConsultationMessage> */
    public function messages(string $sessionId, string $actorId): Collection
    {
        $this->breakGlass->authorize($actorId, $sessionId, 'messages');

        return ConsultationMessage::query()->where('session_id', $sessionId)->orderBy('id')->limit(2000)->get();
    }
}

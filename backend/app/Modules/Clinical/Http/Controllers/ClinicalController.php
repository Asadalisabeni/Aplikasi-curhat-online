<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers;

use App\Modules\Clinical\Application\ClinicalRecords;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\ConsultationSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClinicalController
{
    private const MAX = 20000;

    public function __construct(private readonly ClinicalRecords $records) {}

    /** The professional's private note for the session (latest version), or null. */
    public function note(Request $request, string $sessionId): JsonResponse
    {
        return new JsonResponse(['data' => self::formatNote($this->records->latestNote($sessionId, self::user($request)))]);
    }

    /** Saves a new version. Earlier versions are kept unchanged. */
    public function saveNote(Request $request, string $sessionId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.self::MAX]]);

        return new JsonResponse(['data' => self::formatNote($this->records->saveNote($sessionId, self::user($request), $data['body']))]);
    }

    public function summary(Request $request, string $sessionId): JsonResponse
    {
        return new JsonResponse(['data' => self::formatSummary($this->records->summaryForProfessional($sessionId, self::user($request)))]);
    }

    /** Editable until shared. */
    public function saveSummary(Request $request, string $sessionId): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.self::MAX]]);

        return new JsonResponse(['data' => self::formatSummary($this->records->saveSummary($sessionId, self::user($request), $data['body']))]);
    }

    /** "Bagikan ke klien": the summary becomes visible to the client and can no longer change. */
    public function shareSummary(Request $request, string $sessionId): JsonResponse
    {
        return new JsonResponse(['data' => self::formatSummary($this->records->shareSummary($sessionId, self::user($request)))]);
    }

    /** The client's view of a shared summary. */
    public function clientSummary(Request $request, string $sessionId): JsonResponse
    {
        $s = $this->records->summaryForClient($sessionId, self::user($request));

        return new JsonResponse(['data' => ['body' => $s->body, 'shared_at' => $s->shared_at?->toIso8601String()]]);
    }

    private static function user(Request $request): string
    {
        return (string) $request->user()?->getAuthIdentifier();
    }

    /** @return array<string, mixed>|null */
    private static function formatNote(?ClinicalNote $n): ?array
    {
        return $n === null ? null : ['version' => $n->version, 'body' => $n->body, 'saved_at' => $n->created_at->toIso8601String()];
    }

    /** @return array<string, mixed>|null */
    private static function formatSummary(?ConsultationSummary $s): ?array
    {
        return $s === null ? null : [
            'body' => $s->body,
            'shared_at' => $s->shared_at?->toIso8601String(),
            'updated_at' => $s->updated_at->toIso8601String(),
        ];
    }
}

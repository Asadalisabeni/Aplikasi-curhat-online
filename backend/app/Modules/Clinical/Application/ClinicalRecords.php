<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\ConsultationSummary;
use App\Modules\Consultation\Contracts\SessionDirectory;
use App\Modules\Consultation\Contracts\SessionSnapshot;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Critical test #15: clinical notes are readable only by their author (the session's professional);
 * summaries by that professional and, once shared, the session's client. Anyone else — other
 * professionals, admins, support — gets 404. Every read and write is audited without content.
 */
final class ClinicalRecords
{
    public function __construct(private readonly SessionDirectory $sessions, private readonly AuditLogger $audit) {}

    public function latestNote(string $sessionId, string $userId): ?ClinicalNote
    {
        $this->asProfessional($sessionId, $userId);
        $note = ClinicalNote::query()->where('session_id', $sessionId)->where('author_id', $userId)->orderByDesc('version')->first();
        if ($note !== null) {
            $this->audit->record('clinical_note.viewed', $userId, 'consultation_session', $sessionId, ['version' => $note->version]);
        }

        return $note;
    }

    public function saveNote(string $sessionId, string $userId, string $body): ClinicalNote
    {
        $this->asProfessional($sessionId, $userId);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return DB::transaction(function () use ($sessionId, $userId, $body): ClinicalNote {
                    $version = (int) ClinicalNote::query()->where('session_id', $sessionId)->where('author_id', $userId)->max('version') + 1;
                    $note = ClinicalNote::query()->create([
                        'session_id' => $sessionId, 'author_id' => $userId, 'version' => $version, 'body' => $body, 'created_at' => now(),
                    ]);
                    $this->audit->record('clinical_note.saved', $userId, 'consultation_session', $sessionId, ['version' => $version]);

                    return $note;
                });
            } catch (UniqueConstraintViolationException) {
                // Two saves at once: retry with the next version number.
            }
        }

        throw new DomainProblem('conflict', __('problems.http_error'), 409);
    }

    public function summaryForProfessional(string $sessionId, string $userId): ?ConsultationSummary
    {
        $this->asProfessional($sessionId, $userId);

        return ConsultationSummary::query()->where('session_id', $sessionId)->first();
    }

    public function saveSummary(string $sessionId, string $userId, string $body): ConsultationSummary
    {
        $this->asProfessional($sessionId, $userId);
        $summary = ConsultationSummary::query()->firstOrNew(['session_id' => $sessionId]);
        if ($summary->shared_at !== null) {
            throw new DomainProblem('summary-shared', __('clinical.summary_shared'), 409);
        }
        $summary->fill(['author_id' => $userId, 'body' => $body])->save();
        $this->audit->record('consultation_summary.saved', $userId, 'consultation_session', $sessionId);

        return $summary;
    }

    public function shareSummary(string $sessionId, string $userId): ConsultationSummary
    {
        $this->asProfessional($sessionId, $userId);
        $summary = ConsultationSummary::query()->where('session_id', $sessionId)->first()
            ?? throw new DomainProblem('summary-missing', __('clinical.summary_missing'), 409);
        if ($summary->shared_at === null) {
            $summary->forceFill(['shared_at' => now()])->save();
            $this->audit->record('consultation_summary.shared', $userId, 'consultation_session', $sessionId);
        }

        return $summary;
    }

    /** The client sees the summary only after the professional shared it. */
    public function summaryForClient(string $sessionId, string $userId): ConsultationSummary
    {
        $session = $this->sessions->find($sessionId);
        $summary = $session !== null && $session->clientId === $userId
            ? ConsultationSummary::query()->where('session_id', $sessionId)->whereNotNull('shared_at')->first()
            : null;
        if ($summary === null) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        $this->audit->record('consultation_summary.viewed', $userId, 'consultation_session', $sessionId);

        return $summary;
    }

    private function asProfessional(string $sessionId, string $userId): SessionSnapshot
    {
        $session = $this->sessions->find($sessionId);
        if ($session === null || $session->professionalUserId !== $userId) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }

        return $session;
    }
}

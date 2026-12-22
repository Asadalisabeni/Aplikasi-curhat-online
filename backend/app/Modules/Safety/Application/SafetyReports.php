<?php

declare(strict_types=1);

namespace App\Modules\Safety\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Consultation\Contracts\SessionDirectory;
use App\Modules\Safety\Domain\IncidentKind;
use App\Modules\Safety\Domain\IncidentStatus;
use App\Modules\Safety\Domain\Severity;
use App\Modules\Safety\Models\SafetyIncident;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\Log;

/**
 * Records incidents for human review (SAF-04, SAF-05). It never contacts third parties and never
 * takes clinical decisions; what happens next follows the procedure approved by the Clinical Lead.
 */
final class SafetyReports
{
    public function __construct(private readonly SessionDirectory $sessions, private readonly AuditLogger $audit) {}

    /** SAF-04: the session's professional flags a risk and what they did about it. */
    public function raiseByProfessional(string $sessionId, string $userId, IncidentKind $kind, Severity $severity, string $description, ?string $actionsTaken): SafetyIncident
    {
        $session = $this->sessions->find($sessionId);
        if ($session === null || $session->professionalUserId !== $userId) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        if ($kind === IncidentKind::AbuseByProfessional) {
            throw new DomainProblem('validation-failed', __('problems.validation_failed'), 422, errors: ['kind' => [__('validation.in', ['attribute' => 'kind'])]]);
        }

        return $this->store($sessionId, $userId, 'professional', $kind, $severity, $description, $actionsTaken);
    }

    /** SAF-05: the client reports the professional's conduct. Immediate danger goes to the urgent queue. */
    public function reportByClient(string $sessionId, string $userId, string $description, bool $immediateDanger): SafetyIncident
    {
        $session = $this->sessions->find($sessionId);
        if ($session === null || $session->clientId !== $userId) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }

        return $this->store($sessionId, $userId, 'client', IncidentKind::AbuseByProfessional, $immediateDanger ? Severity::Critical : Severity::Medium, $description, null);
    }

    public function review(SafetyIncident $incident, string $reviewerId, IncidentStatus $status): SafetyIncident
    {
        if ($incident->reporter_id === $reviewerId) {
            throw new DomainProblem('self-review', __('problems.forbidden'), 403);
        }
        $incident->forceFill(['status' => $status, 'reviewed_by' => $reviewerId, 'reviewed_at' => now()])->save();
        $this->audit->record('safety_incident.reviewed', $reviewerId, 'safety_incident', $incident->id, ['status' => $status->value]);

        return $incident;
    }

    private function store(string $sessionId, string $userId, string $role, IncidentKind $kind, Severity $severity, string $description, ?string $actionsTaken): SafetyIncident
    {
        $incident = SafetyIncident::query()->create([
            'session_id' => $sessionId,
            'reporter_id' => $userId,
            'reporter_role' => $role,
            'kind' => $kind,
            'severity' => $severity,
            'description' => $description,
            'actions_taken' => $actionsTaken,
            'status' => IncidentStatus::Open,
        ]);
        $this->audit->record('safety_incident.raised', $userId, 'safety_incident', $incident->id, [
            'kind' => $kind->value, 'severity' => $severity->value, 'reporter_role' => $role,
        ]);
        if ($severity->urgent()) {
            // Operational alert without content; paging the on-call safety officer is wired with Notifications.
            Log::warning('safety.incident_urgent', ['incident_id' => $incident->id, 'severity' => $severity->value]);
        }

        return $incident;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Safety\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Consultation\Contracts\SessionDirectory;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Safety\Contracts\BreakGlass;
use App\Modules\Safety\Domain\BreakGlassCategory;
use App\Modules\Safety\Domain\BreakGlassStatus;
use App\Modules\Safety\Models\BreakGlassGrant;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * DL-006: request → approval by a different person → read-only access for a limited time, one session only.
 * There is no emergency self-approval until the Clinical Lead approves an emergency SOP.
 */
final class BreakGlassAccess implements BreakGlass
{
    public function __construct(
        private readonly SessionDirectory $sessions,
        private readonly UserDirectory $users,
        private readonly AuditLogger $audit,
        private readonly Settings $settings,
    ) {}

    public function request(string $actorId, string $sessionId, BreakGlassCategory $category, string $reason, ?string $incidentId = null): BreakGlassGrant
    {
        $this->require($actorId, Permission::BreakGlassRequest);
        if ($this->sessions->find($sessionId) === null) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        if (mb_strlen(trim($reason)) < 20) {
            throw new DomainProblem('validation-failed', __('safety.break_glass_reason'), 422, errors: ['reason' => [__('safety.break_glass_reason')]]);
        }
        $open = BreakGlassGrant::query()->where('requested_by', $actorId)->where('session_id', $sessionId)
            ->where(fn ($q) => $q->where('status', BreakGlassStatus::Requested->value)
                ->orWhere(fn ($q) => $q->where('status', BreakGlassStatus::Approved->value)->where('expires_at', '>', now())))
            ->exists();
        if ($open) {
            throw new DomainProblem('break-glass-open', __('safety.break_glass_open'), 409);
        }

        $grant = BreakGlassGrant::query()->create([
            'session_id' => $sessionId, 'incident_id' => $incidentId, 'requested_by' => $actorId,
            'category' => $category, 'reason' => trim($reason), 'status' => BreakGlassStatus::Requested,
        ]);
        $this->audit->record('break_glass.requested', $actorId, 'consultation_session', $sessionId, ['grant_id' => $grant->id, 'category' => $category->value]);
        Log::warning('break_glass.requested', ['grant_id' => $grant->id, 'category' => $category->value]);

        return $grant;
    }

    public function approve(BreakGlassGrant $grant, string $actorId, ?string $note = null): BreakGlassGrant
    {
        $minutes = (int) $this->settings->get('break_glass.grant_minutes', null, 60);

        return $this->decide($grant, $actorId, BreakGlassStatus::Approved, $note, ['expires_at' => now()->addMinutes($minutes)]);
    }

    public function reject(BreakGlassGrant $grant, string $actorId, string $note): BreakGlassGrant
    {
        return $this->decide($grant, $actorId, BreakGlassStatus::Rejected, $note);
    }

    /** The requester (done early) or an approver can end an active grant. */
    public function revoke(BreakGlassGrant $grant, string $actorId): BreakGlassGrant
    {
        return DB::transaction(function () use ($grant, $actorId): BreakGlassGrant {
            $locked = BreakGlassGrant::query()->lockForUpdate()->findOrFail($grant->id);
            if (! $locked->isActive()) {
                throw new DomainProblem('invalid-transition', __('safety.break_glass_inactive'), 409);
            }
            if ($locked->requested_by !== $actorId) {
                $this->require($actorId, Permission::BreakGlassApprove);
            }
            $locked->forceFill(['status' => BreakGlassStatus::Revoked, 'revoked_by' => $actorId, 'revoked_at' => now()])->save();
            $this->audit->record('break_glass.revoked', $actorId, 'consultation_session', $locked->session_id, ['grant_id' => $locked->id]);

            return $locked;
        });
    }

    public function authorize(string $actorId, string $sessionId, string $what): string
    {
        $grant = BreakGlassGrant::query()->where('requested_by', $actorId)->where('session_id', $sessionId)
            ->where('status', BreakGlassStatus::Approved->value)->where('expires_at', '>', now())->first();
        // The permission is re-checked on every access: a suspended or demoted officer loses access at once.
        if ($grant === null || ! $this->users->hasPermission($actorId, Permission::BreakGlassRequest)) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        $grant->forceFill(['access_count' => $grant->access_count + 1, 'last_accessed_at' => now()])->save();
        $this->audit->record('break_glass.accessed', $actorId, 'consultation_session', $sessionId, ['grant_id' => $grant->id, 'what' => $what]);

        return $grant->id;
    }

    /** @param  array<string, mixed>  $extra */
    private function decide(BreakGlassGrant $grant, string $actorId, BreakGlassStatus $to, ?string $note, array $extra = []): BreakGlassGrant
    {
        $this->require($actorId, Permission::BreakGlassApprove);

        return DB::transaction(function () use ($grant, $actorId, $to, $note, $extra): BreakGlassGrant {
            $locked = BreakGlassGrant::query()->lockForUpdate()->findOrFail($grant->id);
            if ($locked->status !== BreakGlassStatus::Requested) {
                throw new DomainProblem('invalid-transition', __('safety.break_glass_decided'), 409);
            }
            if ($locked->requested_by === $actorId) {
                throw new DomainProblem('four-eyes', __('safety.break_glass_four_eyes'), 403);
            }
            $locked->forceFill(['status' => $to, 'decided_by' => $actorId, 'decided_at' => now(), 'decision_note' => $note] + $extra)->save();
            $this->audit->record('break_glass.'.$to->value, $actorId, 'consultation_session', $locked->session_id, [
                'grant_id' => $locked->id, 'expires_at' => $locked->expires_at?->toIso8601String(),
            ]);
            // Stand-in for notifying the DPO and the Clinical Lead until the notification module exists.
            Log::warning('break_glass.'.$to->value, ['grant_id' => $locked->id]);

            return $locked;
        });
    }

    private function require(string $actorId, Permission $permission): void
    {
        if (! $this->users->hasPermission($actorId, $permission)) {
            throw new DomainProblem('forbidden', __('problems.forbidden'), 403);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Professional\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Professional\Domain\CredentialStatus;
use App\Modules\Professional\Domain\CredentialType;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Models\ProfessionalCredential;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;

/**
 * Verification decisions by a verification officer. Authorization (professionals.verify) is checked
 * by the caller; this class enforces state transitions, reasons and the audit trail.
 */
final class ProfessionalVerifier
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $validCredentialIds  credentials the officer checked against the issuing registry
     */
    public function approve(ProfessionalProfile $profile, string $reviewerId, array $validCredentialIds, ?string $note = null): void
    {
        $this->assertNotSelf($profile, $reviewerId);
        $this->assertStatus($profile, VerificationStatus::Submitted);

        $licences = $profile->credentials()->whereIn('id', $validCredentialIds)->get()
            ->filter(fn (ProfessionalCredential $c) => $c->type === CredentialType::PracticeLicense && ! $c->isExpired());
        if ($licences->isEmpty()) {
            throw new DomainProblem('licence-not-confirmed', __('professional.licence_not_confirmed'), 422);
        }

        DB::transaction(function () use ($profile, $reviewerId, $validCredentialIds, $note): void {
            $profile->credentials()->whereIn('id', $validCredentialIds)->update(['status' => CredentialStatus::Valid->value]);
            $profile->credentials()->whereNotIn('id', $validCredentialIds)->where('status', CredentialStatus::Pending->value)
                ->update(['status' => CredentialStatus::Rejected->value]);
            $profile->forceFill(['verification_status' => VerificationStatus::Verified, 'verified_at' => now()])->save();
            $profile->verifications()->create(['status' => VerificationStatus::Verified, 'reviewer_id' => $reviewerId, 'reason' => $note]);
            $this->audit->record('professional.verified', $reviewerId, 'professional', $profile->id, [
                'valid_credentials' => $validCredentialIds,
            ]);
        });
    }

    public function reject(ProfessionalProfile $profile, string $reviewerId, string $reason): void
    {
        $this->assertNotSelf($profile, $reviewerId);
        $this->assertStatus($profile, VerificationStatus::Submitted);
        $reason = $this->requireReason($reason);

        DB::transaction(function () use ($profile, $reviewerId, $reason): void {
            $profile->forceFill(['verification_status' => VerificationStatus::Rejected])->save();
            $profile->verifications()->create(['status' => VerificationStatus::Rejected, 'reviewer_id' => $reviewerId, 'reason' => $reason]);
            $this->audit->record('professional.rejected', $reviewerId, 'professional', $profile->id, ['reason' => $reason]);
        });
    }

    /** Stops new bookings immediately. Handling of already-booked sessions is defined in Phase 5/6. */
    public function suspend(ProfessionalProfile $profile, string $reviewerId, string $reason): void
    {
        $this->assertNotSelf($profile, $reviewerId);
        $this->assertStatus($profile, VerificationStatus::Verified);
        $reason = $this->requireReason($reason);

        DB::transaction(function () use ($profile, $reviewerId, $reason): void {
            $profile->forceFill(['verification_status' => VerificationStatus::Suspended, 'accepting_bookings' => false])->save();
            $profile->verifications()->create(['status' => VerificationStatus::Suspended, 'reviewer_id' => $reviewerId, 'reason' => $reason]);
            $this->audit->record('professional.suspended', $reviewerId, 'professional', $profile->id, ['reason' => $reason]);
        });
    }

    private function assertStatus(ProfessionalProfile $profile, VerificationStatus $expected): void
    {
        if ($profile->verification_status !== $expected) {
            throw new DomainProblem('invalid-transition', __('professional.invalid_transition'), 409);
        }
    }

    /** Separation of duties: nobody verifies their own application. */
    private function assertNotSelf(ProfessionalProfile $profile, string $reviewerId): void
    {
        if ($profile->user_id === $reviewerId) {
            throw new DomainProblem('self-review', __('professional.self_review'), 403);
        }
    }

    private function requireReason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new DomainProblem('reason-required', __('professional.reason_required'), 422);
        }

        return $reason;
    }
}

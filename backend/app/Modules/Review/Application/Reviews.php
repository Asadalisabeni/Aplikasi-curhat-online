<?php

declare(strict_types=1);

namespace App\Modules\Review\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Review\Domain\ReportStatus;
use App\Modules\Review\Domain\ReviewStatus;
use App\Modules\Review\Models\Review;
use App\Modules\Review\Models\ReviewReport;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Critical test #11 (DL-006): one review per completed appointment, by its client, within the review window.
 * Shown anonymously; moderators can hide (never delete); professionals can report.
 */
final class Reviews
{
    public function __construct(
        private readonly AppointmentDirectory $appointments,
        private readonly Settings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function submit(string $appointmentId, string $clientId, int $rating, ?string $comment): Review
    {
        $appointment = $this->appointments->find($appointmentId);
        if ($appointment === null || $appointment->clientId !== $clientId) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        if ($appointment->status !== AppointmentStatus::Completed) {
            throw new DomainProblem('not-reviewable', __('review.not_completed'), 409);
        }
        $days = (int) $this->settings->get('reviews.window_days', null, 14);
        if ($appointment->endsAt->addDays($days)->isPast()) {
            throw new DomainProblem('review-window-closed', __('review.window_closed', ['days' => $days]), 409);
        }
        $existing = Review::query()->where('appointment_id', $appointmentId)->first();
        if ($existing !== null) {
            throw new DomainProblem('already-reviewed', __('review.already_reviewed'), 409);
        }
        $comment = $comment === null ? null : (trim($comment) === '' ? null : trim($comment));

        try {
            return DB::transaction(function () use ($appointment, $clientId, $rating, $comment): Review {
                $review = Review::query()->create([
                    'appointment_id' => $appointment->id, 'client_id' => $clientId, 'professional_id' => $appointment->professionalId,
                    'rating' => $rating, 'comment' => $comment, 'status' => ReviewStatus::Published,
                ]);
                $this->refreshStats($appointment->professionalId);
                $this->audit->record('review.submitted', $clientId, 'review', $review->id, ['rating' => $rating, 'has_comment' => $comment !== null]);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainProblem('already-reviewed', __('review.already_reviewed'), 409);
        }
    }

    public function report(Review $review, string $professionalUserId, string $reason): ReviewReport
    {
        try {
            $report = DB::transaction(fn () => ReviewReport::query()->create([
                'review_id' => $review->id, 'reported_by' => $professionalUserId, 'reason' => $reason, 'status' => ReportStatus::Open,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw new DomainProblem('already-reported', __('review.already_reported'), 409);
        }
        $this->audit->record('review.reported', $professionalUserId, 'review', $review->id, ['report_id' => $report->id]);

        return $report;
    }

    public function hide(Review $review, string $actorId, string $reason): Review
    {
        return $this->moderate($review, $actorId, ReviewStatus::Hidden, $reason, ReportStatus::Upheld);
    }

    public function restore(Review $review, string $actorId, string $reason): Review
    {
        return $this->moderate($review, $actorId, ReviewStatus::Published, $reason, ReportStatus::Dismissed);
    }

    /** Keeps the review visible and closes its open reports. */
    public function dismissReports(Review $review, string $actorId): int
    {
        $n = $this->closeReports($review, $actorId, ReportStatus::Dismissed);
        $this->audit->record('review.reports_dismissed', $actorId, 'review', $review->id, ['count' => $n]);

        return $n;
    }

    private function moderate(Review $review, string $actorId, ReviewStatus $to, string $reason, ReportStatus $reports): Review
    {
        return DB::transaction(function () use ($review, $actorId, $to, $reason, $reports): Review {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->id);
            if ($locked->client_id === $actorId) {
                throw new DomainProblem('four-eyes', __('problems.forbidden'), 403);
            }
            if ($locked->status === $to) {
                return $locked;
            }
            $locked->forceFill(['status' => $to, 'moderated_by' => $actorId, 'moderated_at' => now(), 'moderation_reason' => $reason])->save();
            $this->closeReports($locked, $actorId, $reports);
            $this->refreshStats($locked->professional_id);
            $this->audit->record('review.'.($to === ReviewStatus::Hidden ? 'hidden' : 'restored'), $actorId, 'review', $locked->id);

            return $locked;
        });
    }

    private function closeReports(Review $review, string $actorId, ReportStatus $status): int
    {
        return ReviewReport::query()->where('review_id', $review->id)->where('status', ReportStatus::Open->value)
            ->update(['status' => $status->value, 'resolved_by' => $actorId, 'resolved_at' => now(), 'updated_at' => now()]);
    }

    private function refreshStats(string $professionalId): void
    {
        $row = Review::query()->where('professional_id', $professionalId)->where('status', ReviewStatus::Published->value)
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(rating), 0) AS s')->first();
        DB::table('professional_review_stats')->upsert(
            [['professional_id' => $professionalId, 'review_count' => (int) ($row->n ?? 0), 'rating_sum' => (int) ($row->s ?? 0), 'updated_at' => now()]],
            ['professional_id'], ['review_count', 'rating_sum', 'updated_at'],
        );
    }
}

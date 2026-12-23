<?php

declare(strict_types=1);

namespace App\Modules\Review\Http\Controllers;

use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Review\Application\Reviews;
use App\Modules\Review\Contracts\ReviewStats;
use App\Modules\Review\Domain\ReviewStatus;
use App\Modules\Review\Models\Review;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReviewController
{
    public function __construct(private readonly Reviews $reviews, private readonly ProfessionalDirectory $professionals, private readonly ReviewStats $stats) {}

    /** Review a completed appointment (once, within the review window). Requires an Idempotency-Key. */
    public function store(Request $request, string $appointmentId): JsonResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $review = $this->reviews->submit($appointmentId, (string) $request->user()?->getAuthIdentifier(), (int) $data['rating'], $data['comment'] ?? null);

        return new JsonResponse(['data' => $this->own($review)], 201);
    }

    public function show(Request $request, string $appointmentId): JsonResponse
    {
        $review = Review::query()->where('appointment_id', $appointmentId)->where('client_id', (string) $request->user()?->getAuthIdentifier())->first()
            ?? throw new DomainProblem('not-found', __('problems.not_found'), 404);

        return new JsonResponse(['data' => $this->own($review)]);
    }

    /** Public, anonymous: no client id, no appointment, only the month it was written. */
    public function forProfessional(Request $request, string $professionalId): JsonResponse
    {
        $page = Review::query()->where('professional_id', $professionalId)->where('status', ReviewStatus::Published->value)
            ->latest()->orderBy('id')->paginate(20);
        $summary = $this->stats->forProfessionals([$professionalId])[$professionalId];
        $author = $this->anonymousAuthor();

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'author' => $author,
                'written' => $r->created_at->format('Y-m'),
            ])->values(),
            'summary' => ['count' => $summary->count, 'average' => $summary->average],
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** The professional's own reviews, including hidden ones (with the reason). */
    public function mine(Request $request): JsonResponse
    {
        $pro = $this->pro($request);
        $items = Review::query()->where('professional_id', $pro)->latest()->limit(100)->get()
            ->map(fn (Review $r) => [
                'id' => $r->id, 'rating' => $r->rating, 'comment' => $r->comment, 'status' => $r->status->value,
                'written' => $r->created_at->format('Y-m'), 'moderation_reason' => $r->status === ReviewStatus::Hidden ? $r->moderation_reason : null,
            ])->values();

        return new JsonResponse(['data' => $items, 'summary' => (array) $this->stats->forProfessionals([$pro])[$pro]]);
    }

    /** Requires an Idempotency-Key. */
    public function report(Request $request, string $reviewId): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        $review = Review::query()->where('professional_id', $this->pro($request))->findOrFail($reviewId);
        $this->reviews->report($review, (string) $request->user()?->getAuthIdentifier(), $data['reason']);

        return new JsonResponse(['data' => ['status' => 'reported']], 201);
    }

    /** Localised label shown instead of the client ("Klien terverifikasi"). */
    private function anonymousAuthor(): string
    {
        $label = app('translator')->get('review.anonymous_author');

        return is_string($label) ? $label : '';
    }

    /** @return array<string, mixed> */
    private function own(Review $review): array
    {
        return ['id' => $review->id, 'rating' => $review->rating, 'comment' => $review->comment, 'status' => $review->status->value, 'created_at' => $review->created_at->toIso8601String()];
    }

    private function pro(Request $request): string
    {
        return $this->professionals->findByUserId((string) $request->user()?->getAuthIdentifier())->id
            ?? throw new DomainProblem('not-a-professional', __('professional.not_a_professional'), 404);
    }
}

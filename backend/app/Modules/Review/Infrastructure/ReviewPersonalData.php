<?php

declare(strict_types=1);

namespace App\Modules\Review\Infrastructure;

use App\Modules\Review\Models\Review;
use App\Shared\Privacy\PersonalDataContributor;

/** Ratings stay (they are anonymous and feed the professional's average); written comments are removed. */
final class ReviewPersonalData implements PersonalDataContributor
{
    public function section(): string
    {
        return 'reviews';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        return Review::query()->where('client_id', $userId)->orderBy('created_at')->get()->map(fn (Review $r) => [
            'appointment_id' => $r->appointment_id, 'rating' => $r->rating, 'comment' => $r->comment,
            'status' => $r->status->value, 'created_at' => $r->created_at->toIso8601String(),
        ])->all();
    }

    public function deletionBlockers(string $userId): array
    {
        return [];
    }

    public function erase(string $userId): void
    {
        // Query-level update on purpose: the model freezes comments against edits, but erasure is allowed.
        Review::query()->where('client_id', $userId)->whereNotNull('comment')->update(['comment' => null]);
    }
}

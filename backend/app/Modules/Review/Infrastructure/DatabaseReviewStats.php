<?php

declare(strict_types=1);

namespace App\Modules\Review\Infrastructure;

use App\Modules\Review\Contracts\RatingSummary;
use App\Modules\Review\Contracts\ReviewStats;
use Illuminate\Support\Facades\DB;

final class DatabaseReviewStats implements ReviewStats
{
    public function forProfessionals(array $professionalIds): array
    {
        $rows = $professionalIds === [] ? collect() : DB::table('professional_review_stats')->whereIn('professional_id', $professionalIds)->get()->keyBy('professional_id');
        $out = [];
        foreach ($professionalIds as $id) {
            $r = $rows->get($id);
            $n = (int) ($r->review_count ?? 0);
            $out[$id] = new RatingSummary($n, $n > 0 ? round(((int) $r->rating_sum) / $n, 1) : null);
        }

        return $out;
    }
}

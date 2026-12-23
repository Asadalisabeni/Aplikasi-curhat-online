<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Resources;

use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Models\ServiceOffering;
use App\Modules\Professional\Models\Specialization;
use App\Modules\Review\Contracts\RatingSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public profile shown to clients. Never includes the account id, credentials or contact data.
 *
 * @mixin ProfessionalProfile
 */
final class PublicProfessionalResource extends JsonResource
{
    /** Request attribute holding array<string, RatingSummary> for the profiles being rendered. */
    public const RATINGS = 'professional.ratings';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'id' => $this->id,
            'public_name' => $this->public_name,
            'category' => ['code' => $this->category_code, 'name' => $this->category->name($locale)],
            'bio' => $this->bio,
            'years_experience' => $this->years_experience,
            'languages' => $this->languages,
            'specializations' => $this->specializations->map(fn (Specialization $s) => ['code' => $s->code, 'name' => $s->name($locale)])->values(),
            'offerings' => $this->offerings->where('active', true)->sortBy(['method', 'duration_min'])
                ->map(fn (ServiceOffering $o) => OfferingResource::make($o)->resolve())->values(),
            'verified' => true,
            'rating' => (function () use ($request): array {
                $r = $request->attributes->get(self::RATINGS, [])[$this->id] ?? null;

                return ['count' => $r instanceof RatingSummary ? $r->count : 0, 'average' => $r instanceof RatingSummary ? $r->average : null];
            })(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Resources;

use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Models\ServiceOffering;
use App\Modules\Professional\Models\Specialization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public profile shown to clients. Never includes the account id, credentials or contact data.
 *
 * @mixin ProfessionalProfile
 */
final class PublicProfessionalResource extends JsonResource
{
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
        ];
    }
}

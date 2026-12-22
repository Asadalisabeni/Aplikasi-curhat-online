<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Resources;

use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Models\ProfessionalCredential;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Models\ProfessionalVerification;
use App\Modules\Professional\Models\ServiceOffering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The professional's own view of their application.
 *
 * @mixin ProfessionalProfile
 */
final class ApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ProfessionalVerification|null $lastDecision */
        $lastDecision = $this->verifications->first();

        return [
            'id' => $this->id,
            'status' => $this->verification_status->value,
            'category' => $this->category_code,
            'public_name' => $this->public_name,
            'bio' => $this->bio,
            'years_experience' => $this->years_experience,
            'languages' => $this->languages,
            'timezone' => $this->timezone,
            'specializations' => $this->specializations->pluck('code')->values(),
            'accepting_bookings' => $this->accepting_bookings,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'rejection_reason' => $this->verification_status === VerificationStatus::Rejected ? $lastDecision?->reason : null,
            'credentials' => $this->credentials->map(fn (ProfessionalCredential $c) => [
                'id' => $c->id,
                'type' => $c->type->value,
                'number' => $c->maskedNumber(),
                'issuer' => $c->issuer,
                'issued_on' => $c->issued_on?->toDateString(),
                'expires_on' => $c->expires_on?->toDateString(),
                'status' => $c->status->value,
                'file_mime' => $c->file_mime,
                'file_size' => $c->file_size,
            ])->values(),
            'offerings' => $this->offerings->where('active', true)->map(fn (ServiceOffering $o) => OfferingResource::make($o)->resolve())->values(),
        ];
    }
}

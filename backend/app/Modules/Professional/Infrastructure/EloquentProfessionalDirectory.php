<?php

declare(strict_types=1);

namespace App\Modules\Professional\Infrastructure;

use App\Modules\Professional\Contracts\BookableOffering;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Professional\Contracts\ProfessionalSnapshot;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Models\ServiceOffering;
use App\Modules\Settings\Contracts\FeatureFlags;

final class EloquentProfessionalDirectory implements ProfessionalDirectory
{
    public function __construct(private readonly FeatureFlags $flags) {}

    public function find(string $professionalId): ?ProfessionalSnapshot
    {
        $profile = ProfessionalProfile::query()->find($professionalId);

        return $profile === null ? null : self::snapshot($profile);
    }

    public function findByUserId(string $userId): ?ProfessionalSnapshot
    {
        $profile = ProfessionalProfile::query()->where('user_id', $userId)->first();

        return $profile === null ? null : self::snapshot($profile);
    }

    public function publicNames(array $professionalIds): array
    {
        if ($professionalIds === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = ProfessionalProfile::query()->whereIn('id', array_values(array_unique($professionalIds)))
            ->pluck('public_name', 'id')->all();

        return $names;
    }

    public function bookableOffering(string $professionalId, string $offeringId): ?BookableOffering
    {
        $offering = ServiceOffering::query()->with('professional')
            ->where('id', $offeringId)->where('professional_id', $professionalId)->where('active', true)
            ->first();

        if ($offering === null || ! $offering->professional->isBookable()
            || ! $this->flags->enabled($offering->method->featureFlag(), $offering->professional->country_code)
            || ! $this->flags->enabled('professional_category.'.$offering->professional->category_code, $offering->professional->country_code)) {
            return null;
        }

        return new BookableOffering(
            professionalId: $offering->professional_id,
            professionalUserId: $offering->professional->user_id,
            offeringId: $offering->id,
            method: $offering->method->value,
            durationMin: $offering->duration_min,
            priceMinor: $offering->price_minor,
            currency: $offering->currency,
            timezone: $offering->professional->timezone,
            countryCode: $offering->professional->country_code,
        );
    }

    private static function snapshot(ProfessionalProfile $p): ProfessionalSnapshot
    {
        return new ProfessionalSnapshot($p->id, $p->user_id, $p->country_code, $p->timezone, $p->isBookable(), (string) $p->category_code, $p->verification_status === VerificationStatus::Verified);
    }
}

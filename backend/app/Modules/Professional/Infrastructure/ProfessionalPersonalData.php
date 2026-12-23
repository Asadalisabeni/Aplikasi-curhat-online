<?php

declare(strict_types=1);

namespace App\Modules\Professional\Infrastructure;

use App\Modules\Professional\Models\ProfessionalProfile;
use App\Shared\Privacy\PersonalDataContributor;

/**
 * Professional accounts carry licences, earnings and client obligations; closing one is done with the
 * support team (MVP assumption, DL-007), so self-service deletion is blocked for them.
 */
final class ProfessionalPersonalData implements PersonalDataContributor
{
    public function section(): string
    {
        return 'professional_profile';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        $p = ProfessionalProfile::query()->where('user_id', $userId)->first();

        return $p === null ? [] : [
            'public_name' => $p->public_name, 'country' => $p->country_code, 'category' => $p->category_code,
            'verification_status' => $p->verification_status->value,
        ];
    }

    public function deletionBlockers(string $userId): array
    {
        return ProfessionalProfile::query()->where('user_id', $userId)->exists() ? [__('identity.blocker_professional')] : [];
    }

    public function erase(string $userId): void {}
}

<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Models\RefreshToken;
use App\Modules\Identity\Models\User;
use App\Shared\Privacy\PersonalDataContributor;

/** Account and profile. Anonymisation itself is done last by DataRights. */
final class IdentityPersonalData implements PersonalDataContributor
{
    public function section(): string
    {
        return 'account';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        $user = User::query()->with('profile')->find($userId);
        if ($user === null) {
            return [];
        }

        return [
            'email' => $user->email, 'phone' => $user->phone_e164, 'status' => $user->status->value,
            'country' => $user->country_code, 'locale' => $user->locale, 'timezone' => $user->timezone,
            'created_at' => $user->getAttribute('created_at')?->toIso8601String(), 'last_login_at' => $user->last_login_at?->toIso8601String(),
            'profile' => $user->profile === null ? null : [
                'display_name' => $user->profile->display_name, 'pseudonym' => $user->profile->pseudonym, 'date_of_birth' => $user->profile->date_of_birth,
            ],
            'devices' => RefreshToken::query()->where('user_id', $userId)->whereNull('revoked_at')
                ->get(['device_name', 'created_at'])->map(fn ($t) => ['device' => $t->device_name, 'since' => $t->getAttribute('created_at')?->toIso8601String()])->values()->all(),
        ];
    }

    public function deletionBlockers(string $userId): array
    {
        return [];
    }

    public function erase(string $userId): void {}
}

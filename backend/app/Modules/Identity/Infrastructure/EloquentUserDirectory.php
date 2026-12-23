<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Contracts\UserContact;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Identity\Contracts\UserSummary;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Identity\Domain\RoleName;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;

final class EloquentUserDirectory implements UserDirectory
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function find(string $userId): ?UserSummary
    {
        $user = User::query()->find($userId);

        return $user === null ? null : new UserSummary(
            id: $user->id,
            isActive: $user->status === UserStatus::Active,
            countryCode: $user->country_code,
            timezone: $user->timezone,
            emailVerified: $user->email_verified_at !== null,
            phoneVerified: $user->phone_verified_at !== null,
            displayName: $user->profile->pseudonym ?? $user->profile?->display_name,
        );
    }

    public function contact(string $userId): ?UserContact
    {
        $user = User::query()->find($userId);

        return $user === null ? null : new UserContact(
            $user->id, $user->email, $user->email_verified_at !== null, $user->locale, $user->timezone, $user->status === UserStatus::Active,
            $user->status === UserStatus::PendingDeletion,
        );
    }

    public function hasPermission(string $userId, Permission $permission): bool
    {
        $user = User::query()->find($userId);

        return $user !== null && $user->status === UserStatus::Active && $user->can($permission->value);
    }

    public function grantRole(string $userId, RoleName $role, ?string $actorId): void
    {
        $user = User::query()->findOrFail($userId);
        if ($user->hasRole($role->value)) {
            return;
        }

        $user->assignRole($role->value);
        $this->audit->record('user.role_granted', $actorId, 'user', $user->id, ['role' => $role->value]);
    }
}

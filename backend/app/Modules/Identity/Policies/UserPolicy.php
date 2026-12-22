<?php

declare(strict_types=1);

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Identity\Domain\RoleName;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;

/**
 * Staff access to user accounts. No one creates, edits or deletes accounts from the admin panel:
 * accounts come from the apps, and deletion follows the data-deletion workflow (PRV-05).
 */
final class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::UsersView->value);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersView->value);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, User $target): bool
    {
        return false;
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    public function restore(User $actor, User $target): bool
    {
        return false;
    }

    public function forceDelete(User $actor, User $target): bool
    {
        return false;
    }

    public function suspend(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersSuspend->value)
            && ! $actor->is($target)
            && $target->status !== UserStatus::Suspended
            // Only a super admin may suspend a super admin.
            && (! $target->hasRole(RoleName::SuperAdmin->value) || $actor->hasRole(RoleName::SuperAdmin->value));
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersSuspend->value)
            && ! $actor->is($target)
            && $target->status === UserStatus::Suspended;
    }
}

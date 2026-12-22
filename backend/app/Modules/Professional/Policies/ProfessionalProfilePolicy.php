<?php

declare(strict_types=1);

namespace App\Modules\Professional\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Professional\Models\ProfessionalProfile;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Staff access to professional applications: verification officers only (professionals.verify).
 * Applications are changed through verification actions, never edited directly.
 */
final class ProfessionalProfilePolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::ProfessionalsVerify->value);
    }

    public function view(Authorizable $actor, ProfessionalProfile $profile): bool
    {
        return $actor->can(Permission::ProfessionalsVerify->value);
    }

    public function review(Authorizable&Authenticatable $actor, ProfessionalProfile $profile): bool
    {
        return $actor->can(Permission::ProfessionalsVerify->value) && $profile->user_id !== $actor->getAuthIdentifier();
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, ProfessionalProfile $profile): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, ProfessionalProfile $profile): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

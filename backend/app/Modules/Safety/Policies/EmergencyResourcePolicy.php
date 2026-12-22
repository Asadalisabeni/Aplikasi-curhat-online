<?php

declare(strict_types=1);

namespace App\Modules\Safety\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Safety\Models\EmergencyResource;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Emergency contacts are deactivated, never deleted, so the verification history stays. */
final class EmergencyResourcePolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::SafetyResourcesManage->value);
    }

    public function view(Authorizable $actor, EmergencyResource $resource): bool
    {
        return $actor->can(Permission::SafetyResourcesManage->value);
    }

    public function create(Authorizable $actor): bool
    {
        return $actor->can(Permission::SafetyResourcesManage->value);
    }

    public function update(Authorizable $actor, EmergencyResource $resource): bool
    {
        return $actor->can(Permission::SafetyResourcesManage->value);
    }

    public function delete(Authorizable $actor, EmergencyResource $resource): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

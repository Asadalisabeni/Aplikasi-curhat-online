<?php

declare(strict_types=1);

namespace App\Modules\Safety\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Safety\Models\SafetyIncident;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;

/** Incidents contain clinical information: clinical safety officers only, never general admins. */
final class SafetyIncidentPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::IncidentsReview->value);
    }

    public function view(Authorizable $actor, SafetyIncident $incident): bool
    {
        return $actor->can(Permission::IncidentsReview->value);
    }

    public function review(Authorizable&Authenticatable $actor, SafetyIncident $incident): bool
    {
        return $actor->can(Permission::IncidentsReview->value) && $incident->reporter_id !== $actor->getAuthIdentifier();
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, SafetyIncident $incident): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, SafetyIncident $incident): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

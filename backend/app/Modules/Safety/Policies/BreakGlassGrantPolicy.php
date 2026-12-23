<?php

declare(strict_types=1);

namespace App\Modules\Safety\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Safety\Domain\BreakGlassStatus;
use App\Modules\Safety\Models\BreakGlassGrant;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;

/** Requesters see their own requests; approvers see all requests (metadata and reason, never the session content). */
final class BreakGlassGrantPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::BreakGlassRequest->value) || $actor->can(Permission::BreakGlassApprove->value);
    }

    public function view(Authorizable&Authenticatable $actor, BreakGlassGrant $grant): bool
    {
        return $actor->can(Permission::BreakGlassApprove->value)
            || ($actor->can(Permission::BreakGlassRequest->value) && $grant->requested_by === $actor->getAuthIdentifier());
    }

    public function create(Authorizable $actor): bool
    {
        return $actor->can(Permission::BreakGlassRequest->value);
    }

    public function decide(Authorizable&Authenticatable $actor, BreakGlassGrant $grant): bool
    {
        return $actor->can(Permission::BreakGlassApprove->value)
            && $grant->status === BreakGlassStatus::Requested
            && $grant->requested_by !== $actor->getAuthIdentifier();
    }

    /** Only the requester opens the session content, and only while the grant is active. */
    public function open(Authorizable&Authenticatable $actor, BreakGlassGrant $grant): bool
    {
        return $actor->can(Permission::BreakGlassRequest->value) && $grant->requested_by === $actor->getAuthIdentifier() && $grant->isActive();
    }

    public function revoke(Authorizable&Authenticatable $actor, BreakGlassGrant $grant): bool
    {
        return $grant->isActive() && ($grant->requested_by === $actor->getAuthIdentifier() || $actor->can(Permission::BreakGlassApprove->value));
    }

    public function update(Authorizable $actor, BreakGlassGrant $grant): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, BreakGlassGrant $grant): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

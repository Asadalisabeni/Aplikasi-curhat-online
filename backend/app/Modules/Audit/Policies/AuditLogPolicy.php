<?php

declare(strict_types=1);

namespace App\Modules\Audit\Policies;

use App\Modules\Audit\Models\AuditLog;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Audit entries are read-only for everyone, including super admins.
 */
final class AuditLogPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can('audit.view');
    }

    public function view(Authorizable $actor, AuditLog $log): bool
    {
        return $actor->can('audit.view');
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, AuditLog $log): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, AuditLog $log): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

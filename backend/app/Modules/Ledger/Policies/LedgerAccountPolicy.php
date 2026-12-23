<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Ledger\Models\LedgerAccount;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** The ledger is read-only for everyone; money moves only through the finance services. */
final class LedgerAccountPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::FinanceView->value);
    }

    public function view(Authorizable $actor, LedgerAccount $account): bool
    {
        return $actor->can(Permission::FinanceView->value);
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, LedgerAccount $account): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, LedgerAccount $account): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Policies;

use App\Modules\Identity\Domain\Permission;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;

/**
 * Finance records (orders, refunds, withdrawals, settlements, ledger): read with finance.view; changed only
 * through the dedicated actions (refund, approve, complete…), never by editing or deleting a row.
 */
class FinancePolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::FinanceView->value);
    }

    public function view(Authorizable $actor, Model $record): bool
    {
        return $actor->can(Permission::FinanceView->value);
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, Model $record): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, Model $record): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Payment\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Domain\CommissionRuleStatus;
use App\Modules\Payment\Models\CommissionRule;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

final class CommissionRulePolicy extends FinancePolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::FinanceView->value) || $actor->can(Permission::CommissionApprove->value);
    }

    public function view(Authorizable $actor, Model $record): bool
    {
        return $this->viewAny($actor);
    }

    public function propose(Authorizable $actor): bool
    {
        return $actor->can(Permission::CommissionPropose->value);
    }

    /** Four-eyes: never the proposer. */
    public function decide(Authorizable&Authenticatable $actor, CommissionRule $rule): bool
    {
        return $actor->can(Permission::CommissionApprove->value)
            && $rule->status === CommissionRuleStatus::Proposed
            && $rule->proposed_by !== $actor->getAuthIdentifier();
    }
}

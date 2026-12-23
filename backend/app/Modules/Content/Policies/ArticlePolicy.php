<?php

declare(strict_types=1);

namespace App\Modules\Content\Policies;

use App\Modules\Content\Domain\ArticleStatus;
use App\Modules\Content\Models\Article;
use App\Modules\Identity\Domain\Permission;
use Illuminate\Contracts\Auth\Access\Authorizable;

final class ArticlePolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::ContentManage->value);
    }

    public function view(Authorizable $actor, Article $a): bool
    {
        return $actor->can(Permission::ContentManage->value);
    }

    public function create(Authorizable $actor): bool
    {
        return $actor->can(Permission::ContentManage->value);
    }

    /** Text can be edited only before review (or after changes were requested). */
    public function update(Authorizable $actor, Article $a): bool
    {
        return $actor->can(Permission::ContentManage->value) && ($a->status ?? ArticleStatus::Draft)->isEditable();
    }

    public function delete(Authorizable $actor, Article $a): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

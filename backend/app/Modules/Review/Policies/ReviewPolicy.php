<?php

declare(strict_types=1);

namespace App\Modules\Review\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Review\Models\Review;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Moderators read and hide/restore reviews in the admin panel; nobody edits or deletes one. */
final class ReviewPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::ModerationManage->value);
    }

    public function view(Authorizable $actor, Review $review): bool
    {
        return $actor->can(Permission::ModerationManage->value);
    }

    public function moderate(Authorizable $actor, Review $review): bool
    {
        return $actor->can(Permission::ModerationManage->value);
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, Review $review): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, Review $review): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

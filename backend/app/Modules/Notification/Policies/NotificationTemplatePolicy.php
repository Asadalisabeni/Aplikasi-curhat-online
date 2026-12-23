<?php

declare(strict_types=1);

namespace App\Modules\Notification\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Notification\Models\NotificationTemplate;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Templates are managed by admins (9.4) through an audited "change text" action, never edited or deleted directly. */
final class NotificationTemplatePolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function view(Authorizable $actor, NotificationTemplate $t): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function change(Authorizable $actor, NotificationTemplate $t): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, NotificationTemplate $t): bool
    {
        return false;
    }

    public function delete(Authorizable $actor, NotificationTemplate $t): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Settings\Policies;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Settings\Domain\ChangeRule;
use App\Modules\Settings\Models\FeatureFlag;
use App\Modules\Settings\Models\SystemSetting;
use Illuminate\Contracts\Auth\Access\Authorizable;

/** Settings and feature flags: viewed with settings.manage; changes follow ChangeRule; rows are never deleted. */
final class SettingPolicy
{
    public function viewAny(Authorizable $actor): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function view(Authorizable $actor, SystemSetting|FeatureFlag $row): bool
    {
        return $actor->can(Permission::SettingsManage->value);
    }

    public function change(Authorizable $actor, SystemSetting|FeatureFlag $row): bool
    {
        $rule = ChangeRule::for($row->key);
        if ($rule === ChangeRule::Locked) {
            return false;
        }
        foreach ($rule->permissions() as $permission) {
            if (! $actor->can($permission->value)) {
                return false;
            }
        }

        return true;
    }

    public function create(Authorizable $actor): bool
    {
        return false;
    }

    public function update(Authorizable $actor, SystemSetting|FeatureFlag $row): bool
    {
        return false; // changes go through the audited "change" action, not the edit form
    }

    public function delete(Authorizable $actor, SystemSetting|FeatureFlag $row): bool
    {
        return false;
    }

    public function deleteAny(Authorizable $actor): bool
    {
        return false;
    }
}

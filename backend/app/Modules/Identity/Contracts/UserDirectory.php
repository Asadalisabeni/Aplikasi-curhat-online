<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Domain\Permission;
use App\Modules\Identity\Domain\RoleName;

interface UserDirectory
{
    public function find(string $userId): ?UserSummary;

    /** Idempotent; audited by the implementation. */
    public function grantRole(string $userId, RoleName $role, ?string $actorId): void;

    public function contact(string $userId): ?UserContact;

    /** False for unknown or inactive users. */
    public function hasPermission(string $userId, Permission $permission): bool;
}

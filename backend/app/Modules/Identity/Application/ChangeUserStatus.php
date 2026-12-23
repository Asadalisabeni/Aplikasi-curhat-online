<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Suspends or reactivates an account. Suspension revokes every session immediately.
 * Authorization is checked by the caller (UserPolicy::suspend); this class enforces invariants.
 */
final class ChangeUserStatus
{
    public function __construct(private readonly TokenService $tokens, private readonly AuditLogger $audit) {}

    public function suspend(User $target, User $actor, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new InvalidArgumentException('A suspension reason of at least 10 characters is required.');
        }
        if ($target->is($actor)) {
            throw new InvalidArgumentException('Staff cannot suspend their own account.');
        }
        if (in_array($target->status, [UserStatus::Deleted, UserStatus::PendingDeletion], true)) {
            throw new InvalidArgumentException('Deleted accounts, or accounts awaiting deletion, cannot be suspended.');
        }

        DB::transaction(function () use ($target, $actor, $reason): void {
            $from = $target->status;
            $target->forceFill(['status' => UserStatus::Suspended])->save();
            $this->tokens->revokeAllForUser($target, 'suspended');
            $this->audit->record('user.suspended', $actor->id, 'user', $target->id, [
                'from' => $from->value, 'reason' => $reason,
            ]);
        });
    }

    public function reactivate(User $target, User $actor, string $reason): void
    {
        if ($target->status !== UserStatus::Suspended) {
            throw new InvalidArgumentException('Only suspended accounts can be reactivated.');
        }

        DB::transaction(function () use ($target, $actor, $reason): void {
            $target->forceFill(['status' => UserStatus::Active])->save();
            $this->audit->record('user.reactivated', $actor->id, 'user', $target->id, ['reason' => trim($reason)]);
        });
    }
}

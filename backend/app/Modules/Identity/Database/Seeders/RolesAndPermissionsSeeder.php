<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Seeders;

use App\Modules\Identity\Domain\Permission as P;
use App\Modules\Identity\Domain\RoleName as R;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Reference data, safe for every environment. Least privilege: no staff role gets everything automatically.
 * See docs/03-security/security-architecture.md §3.
 */
final class RolesAndPermissionsSeeder extends Seeder
{
    /** @var array<string, list<P>> */
    private const GRANTS = [
        'admin' => [P::UsersView, P::UsersSuspend, P::ContentManage, P::SettingsManage, P::BookingsView],
        'finance_admin' => [P::FinanceView, P::WithdrawalsApprove, P::CommissionPropose, P::RefundsManage, P::SettlementsRecord],
        'verification_officer' => [P::ProfessionalsVerify],
        'moderator' => [P::ModerationManage],
        'customer_support' => [P::UsersView, P::SupportTickets, P::BookingsView],
        'super_admin' => [P::RolesManage, P::SettingsManage, P::CommissionApprove, P::AuditView, P::BreakGlassApprove, P::UsersView],
        'clinical_safety_officer' => [P::IncidentsReview, P::BreakGlassRequest, P::SafetyResourcesManage],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (P::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (R::cases() as $role) {
            $model = Role::findOrCreate($role->value, 'web');
            $model->syncPermissions(array_map(fn (P $p) => $p->value, self::GRANTS[$role->value] ?? []));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

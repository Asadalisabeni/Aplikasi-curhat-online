<?php

use App\Modules\Identity\Domain\RoleName;
use App\Modules\Identity\Models\User;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('seeds all ten roles', function () {
    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(collect(RoleName::cases())->map->value->sort()->values()->all());
});

it('gives no staff role every permission automatically', function () {
    $all = Permission::query()->count();

    foreach (RoleName::staffValues() as $role) {
        expect(Role::findByName($role)->permissions()->count())->toBeLessThan($all);
    }
});

it('keeps finance approval away from general admins and support', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $support = User::factory()->create()->assignRole('customer_support');
    $finance = User::factory()->create()->assignRole('finance_admin');

    expect($admin->can('withdrawals.approve'))->toBeFalse()
        ->and($support->can('withdrawals.approve'))->toBeFalse()
        ->and($finance->can('withdrawals.approve'))->toBeTrue();
});

it('lets only active staff into the admin panel', function () {
    $panel = Filament::getPanel('admin');

    expect(User::factory()->create()->assignRole('client')->canAccessPanel($panel))->toBeFalse()
        ->and(User::factory()->create()->assignRole('professional')->canAccessPanel($panel))->toBeFalse()
        ->and(User::factory()->create()->assignRole('admin')->canAccessPanel($panel))->toBeTrue()
        ->and(User::factory()->suspended()->create()->assignRole('admin')->canAccessPanel($panel))->toBeFalse();
});

it('requires multi-factor authentication on the admin panel', function () {
    expect(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired())->toBeTrue();
});

it('redirects guests away from the admin panel', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

<?php

use App\Filament\Admin\Resources\AuditLogs\Pages\ManageAuditLogs;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Application\TokenService;
use App\Modules\Identity\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->create(['email' => 'admin@example.com'])->assignRole('admin');
    $this->client = User::factory()->create(['email' => 'client@example.com'])->assignRole('client');
});

it('lists users for staff with users.view', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListUsers::class)->assertOk()->assertCanSeeTableRecords([$this->client]);
});

it('hides the user list from staff without users.view', function () {
    $this->actingAs(User::factory()->create()->assignRole('moderator'));

    Livewire::test(ListUsers::class)->assertForbidden();
});

it('offers no create, edit or delete', function () {
    expect(UserResource::getPages())->toHaveKeys(['index', 'view'])->not->toHaveKeys(['create', 'edit'])
        ->and($this->admin->can('delete', $this->client))->toBeFalse();
});

it('does not show the date of birth on the user page', function () {
    $this->actingAs($this->admin);

    Livewire::test(ViewUser::class, ['record' => $this->client->getKey()])->assertOk()->assertDontSee('1995-05-17');
});

it('suspends a user with a reason, revokes sessions and audits it', function () {
    app(TokenService::class)->issue($this->client, 'Phone', null, null);
    $this->actingAs($this->admin);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('suspend')->table($this->client), ['reason' => 'Pelanggaran pedoman komunitas berulang'])
        ->assertHasNoFormErrors();

    $this->client->refresh();
    expect($this->client->status->value)->toBe('suspended')
        ->and($this->client->tokens()->count())->toBe(0)
        ->and($this->client->refreshTokens()->whereNull('revoked_at')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'user.suspended')->where('subject_id', $this->client->id)->value('actor_id'))->toBe($this->admin->id);
});

it('requires a meaningful suspension reason', function () {
    $this->actingAs($this->admin);

    Livewire::test(ListUsers::class)
        ->callAction(TestAction::make('suspend')->table($this->client), ['reason' => 'x'])
        ->assertHasFormErrors(['reason']);

    expect($this->client->refresh()->status->value)->toBe('active');
});

it('reactivates a suspended user', function () {
    $this->client->forceFill(['status' => 'suspended'])->save();
    $this->actingAs($this->admin);

    Livewire::test(ViewUser::class, ['record' => $this->client->getKey()])
        ->callAction('reactivate', ['reason' => 'Banding diterima setelah peninjauan'])
        ->assertHasNoFormErrors();

    expect($this->client->refresh()->status->value)->toBe('active');
});

it('stops customer support from suspending', function () {
    $this->actingAs(User::factory()->create()->assignRole('customer_support'));

    Livewire::test(ListUsers::class)->assertActionHidden(TestAction::make('suspend')->table($this->client));
});

it('prevents suspending yourself and lets only super admins suspend super admins', function () {
    $super = User::factory()->create()->assignRole('super_admin');

    expect($this->admin->can('suspend', $this->admin))->toBeFalse()
        ->and($this->admin->can('suspend', $super))->toBeFalse()
        ->and(User::factory()->create()->assignRole(['super_admin', 'admin'])->can('suspend', $super))->toBeTrue();
});

it('shows the audit log only to audit.view holders, read-only', function () {
    app(AuditLogger::class)->record('test.event');

    $this->actingAs($this->admin);
    Livewire::test(ManageAuditLogs::class)->assertForbidden();

    $this->actingAs(User::factory()->create()->assignRole('super_admin'));
    Livewire::test(ManageAuditLogs::class)->assertOk()
        ->assertCanSeeTableRecords(AuditLog::query()->get())
        ->assertActionDoesNotExist('create');

    expect(auth()->user()->can('delete', AuditLog::query()->first()))->toBeFalse()
        ->and(auth()->user()->can('update', AuditLog::query()->first()))->toBeFalse();
});

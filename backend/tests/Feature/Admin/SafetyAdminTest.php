<?php

use App\Filament\Admin\Resources\EmergencyResources\Pages\ManageEmergencyResources;
use App\Filament\Admin\Resources\SafetyIncidents\Pages\ListSafetyIncidents;
use App\Filament\Admin\Resources\SafetyIncidents\Pages\ViewSafetyIncident;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Safety\Models\EmergencyResource;
use App\Modules\Safety\Models\SafetyIncident;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->officer = User::factory()->create()->assignRole('clinical_safety_officer');
    $reporter = User::factory()->create();
    $this->incident = SafetyIncident::query()->create([
        'reporter_id' => $reporter->id, 'reporter_role' => 'client', 'kind' => 'abuse_by_professional',
        'severity' => 'critical', 'description' => 'Uraian rahasia insiden', 'status' => 'open',
    ]);
});

it('shows the incident queue without content and audits opening one', function () {
    $this->actingAs($this->officer);

    Livewire::test(ListSafetyIncidents::class)->assertOk()->assertCanSeeTableRecords([$this->incident])->assertDontSee('Uraian rahasia');
    Livewire::test(ViewSafetyIncident::class, ['record' => $this->incident->id])->assertOk()->assertSee('Uraian rahasia insiden');

    expect(AuditLog::query()->where('action', 'safety_incident.viewed')->where('actor_id', $this->officer->id)->count())->toBe(1);
});

it('keeps general admins out of the incident queue', function (string $role) {
    $this->actingAs(User::factory()->create()->assignRole($role));

    Livewire::test(ListSafetyIncidents::class)->assertForbidden();
})->with(['admin', 'super_admin', 'customer_support', 'moderator']);

it('lets the safety officer add a contact that stays hidden until verified', function () {
    $this->actingAs($this->officer);

    Livewire::test(ManageEmergencyResources::class)
        ->callAction('create', ['country_code' => 'id', 'name' => 'Layanan Uji', 'phone' => '000-TEST', 'languages' => ['id'], 'active' => true])
        ->assertHasNoFormErrors();
    $resource = EmergencyResource::query()->sole();
    expect($resource->country_code)->toBe('ID');
    $this->getJson('/api/v1/safety/resources?country=ID')->assertJsonPath('data.resources', []);

    Livewire::test(ManageEmergencyResources::class)->callAction(TestAction::make('verify')->table($resource));
    expect($resource->refresh()->verified_by)->toBe($this->officer->id)
        ->and($resource->review_due_on->toDateString())->toBe(now()->addMonths(6)->toDateString());
    $this->getJson('/api/v1/safety/resources?country=ID')->assertJsonCount(1, 'data.resources');
});

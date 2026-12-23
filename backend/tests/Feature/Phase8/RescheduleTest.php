<?php

// Reschedule (5.5): same professional and service, at least 24 h ahead, once (DL-007 defaults).

use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Models\User;
use App\Modules\Notification\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

function rescheduleAsClient($test, array $s, string $to)
{
    return $test->actingAs($s['client'], 'sanctum')->postJson('/api/v1/appointments/'.$s['appointment'].'/reschedule', ['starts_at' => $to], ['Idempotency-Key' => idempotencyKey()]);
}

it('moves a paid appointment to another free slot once, keeps the payment, and tells both sides', function () {
    $s = paidAppointment($this);
    rescheduleAsClient($this, $s, '2027-03-03T03:00:00Z')->assertOk()->assertJsonPath('data.status', 'confirmed');

    $a = Appointment::query()->findOrFail($s['appointment']);
    expect($a->starts_at->toIso8601String())->toBe('2027-03-03T03:00:00+00:00')
        ->and($a->ends_at->toIso8601String())->toBe('2027-03-03T04:00:00+00:00')
        ->and($a->reschedule_count)->toBe(1)
        ->and($s['order']->fresh()->status->value)->toBe('paid');

    $this->artisan('outbox:relay')->assertSuccessful();
    expect(UserNotification::query()->where('type', 'appointment.rescheduled')->count())->toBe(2);

    rescheduleAsClient($this, $s, '2027-03-04T03:00:00Z')->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'reschedule-limit'));
});

it('refuses less than 24 hours before the start', function () {
    $s = paidAppointment($this);
    $this->travelTo(CarbonImmutable::parse('2027-03-01T03:00:00Z')); // 23 h before
    rescheduleAsClient($this, $s, '2027-03-03T03:00:00Z')->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'reschedule-too-late'));
});

it('refuses a slot that is taken, and never double-books (#6)', function () {
    $s = paidAppointment($this);
    $other = User::factory()->create();
    $this->actingAs($other, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $s['pro']['profile']->id, 'offering_id' => $s['pro']['offering'], 'starts_at' => '2027-03-03T03:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->assertCreated();

    rescheduleAsClient($this, $s, '2027-03-03T03:00:00Z')->assertStatus(409);
    expect(Appointment::query()->findOrFail($s['appointment'])->starts_at->toIso8601String())->toBe('2027-03-02T02:00:00+00:00');
});

it('refuses unpaid appointments and other people\'s appointments', function () {
    $held = heldAppointment($this);
    rescheduleAsClient($this, $held, '2027-03-03T03:00:00Z')->assertStatus(409);

    $paid = paidAppointment($this);
    $stranger = User::factory()->create();
    $this->actingAs($stranger, 'sanctum')->postJson('/api/v1/appointments/'.$paid['appointment'].'/reschedule', ['starts_at' => '2027-03-03T05:00:00Z'], ['Idempotency-Key' => idempotencyKey()])->assertNotFound();
});

it('lets the professional reschedule with a reason, but not another professional', function () {
    $s = paidAppointment($this);
    $this->actingAs($s['pro']['user'], 'sanctum')->postJson('/api/v1/pro/appointments/'.$s['appointment'].'/reschedule',
        ['starts_at' => '2027-03-03T03:00:00Z', 'reason' => 'Ada keperluan mendadak'], ['Idempotency-Key' => idempotencyKey()])
        ->assertOk()->assertJsonPath('data.starts_at', '2027-03-03T03:00:00+00:00');

    $otherPro = bookableProfessional($this, ['public_name' => 'Lain']);
    $this->actingAs($otherPro['user'], 'sanctum')->postJson('/api/v1/pro/appointments/'.$s['appointment'].'/reschedule',
        ['starts_at' => '2027-03-04T03:00:00Z', 'reason' => 'Coba pindahkan'], ['Idempotency-Key' => idempotencyKey()])->assertNotFound();
});

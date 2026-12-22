<?php

// Critical business tests #3 (no bookings before verification), #5 (booking) and #6 (no double booking).

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Models\User;
use App\Modules\Professional\Application\ProfessionalVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
    $this->pro = bookableProfessional($this);
    $this->client = User::factory()->create();
});

function book($test, User $client, array $pro, string $startsAt, ?string $key = null)
{
    return $test->actingAs($client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $pro['profile']->id, 'offering_id' => $pro['offering'], 'starts_at' => $startsAt,
    ], ['Idempotency-Key' => $key ?? idempotencyKey()]);
}

it('books an available slot as a hold with a price snapshot (#5)', function () {
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')
        ->assertCreated()
        ->assertJsonPath('data.status', 'held')
        ->assertJsonPath('data.price_minor', 25000000)
        ->assertJsonPath('data.currency', 'IDR')
        ->assertJsonPath('data.professional_name', $this->pro['profile']->public_name)
        ->assertJsonPath('data.ends_at', '2027-03-02T03:00:00+00:00')
        ->assertJsonPath('data.hold_expires_at', '2027-03-01T00:10:00+00:00');

    $this->getJson('/api/v1/appointments')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.professional_name', $this->pro['profile']->public_name);
    expect(AuditLog::query()->where('action', 'appointment.held')->exists())->toBeTrue();
});

it('requires an Idempotency-Key and replays retries without double booking', function () {
    $this->actingAs($this->client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $this->pro['profile']->id, 'offering_id' => $this->pro['offering'], 'starts_at' => '2027-03-02T02:00:00Z',
    ])->assertStatus(400);

    $key = idempotencyKey();
    $first = book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z', $key)->assertCreated();
    $retry = book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z', $key)->assertCreated();

    expect($retry->json('data.id'))->toBe($first->json('data.id'))
        ->and(Appointment::query()->count())->toBe(1);
});

it('prevents a second client from taking the same slot (#6)', function () {
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated();

    book($this, User::factory()->create(), $this->pro, '2027-03-02T02:00:00Z')
        ->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/slot-unavailable');
});

it('prevents partially overlapping bookings (#6)', function () {
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated();

    book($this, User::factory()->create(), $this->pro, '2027-03-02T02:30:00Z')->assertStatus(409);
    book($this, User::factory()->create(), $this->pro, '2027-03-02T03:00:00Z')->assertCreated(); // back-to-back is fine
});

it('prevents a client from double booking themselves with two professionals (#6)', function () {
    $other = bookableProfessional($this, ['public_name' => 'Dewi Lestari, Psikolog']);
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated();

    book($this, $this->client, $other, '2027-03-02T02:30:00Z')
        ->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/client-overlap');
});

it('rejects times that are not offered slots', function () {
    book($this, $this->client, $this->pro, '2027-03-02T01:00:00Z')->assertStatus(409); // 08:00 WIB, before hours
    book($this, $this->client, $this->pro, '2027-03-02T02:10:00Z')->assertStatus(409); // off-grid
    book($this, $this->client, $this->pro, '2027-03-01T00:30:00Z')->assertStatus(409); // inside minimum notice
    book($this, $this->client, $this->pro, '2027-06-01T02:00:00Z')->assertStatus(409); // beyond horizon
});

it('does not accept bookings for unverified, closed or suspended professionals (#3)', function () {
    $pending = submittedProfessional($this, ['public_name' => 'Masih Ditinjau, Psikolog']);
    $pendingOffering = $pending['profile']->offerings()->value('id');
    $this->actingAs($this->client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $pending['profile']->id, 'offering_id' => $pendingOffering, 'starts_at' => '2027-03-02T02:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/professional-unavailable');

    $this->actingAs($this->pro['user'], 'sanctum')->patchJson('/api/v1/pro/status', ['accepting_bookings' => false])->assertOk();
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertStatus(409);

    $this->actingAs($this->pro['user'], 'sanctum')->patchJson('/api/v1/pro/status', ['accepting_bookings' => true])->assertOk();
    $officer = User::factory()->create()->assignRole('verification_officer');
    app(ProfessionalVerifier::class)->suspend($this->pro['profile']->refresh(), $officer->id, 'Investigasi laporan etik');
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertStatus(409);
});

it('does not let professionals book themselves', function () {
    book($this, $this->pro['user'], $this->pro, '2027-03-02T02:00:00Z')->assertStatus(422);
});

it('caps unpaid holds per client to stop slot hoarding', function () {
    foreach (['02:00', '03:00', '04:00'] as $t) {
        book($this, $this->client, $this->pro, "2027-03-02T{$t}:00Z")->assertCreated();
    }
    book($this, $this->client, $this->pro, '2027-03-02T05:00:00Z')->assertStatus(409)
        ->assertJsonPath('type', config('app.url').'/problems/too-many-holds');
});

it('releases the slot when the client cancels the hold', function () {
    $id = book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated()->json('data.id');
    $this->postJson("/api/v1/appointments/{$id}/cancel", ['reason' => 'Salah pilih jam'], ['Idempotency-Key' => idempotencyKey()])
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    book($this, User::factory()->create(), $this->pro, '2027-03-02T02:00:00Z')->assertCreated();
});

it('expires unpaid holds and frees the slot', function () {
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated();
    $this->travel(11)->minutes();

    expect(app(AppointmentBooking::class)->expireStaleHolds())->toBe(1)
        ->and(Appointment::query()->value('status')->value)->toBe('expired');
    book($this, User::factory()->create(), $this->pro, '2027-03-02T02:00:00Z')->assertCreated();
});

it('frees stale holds at booking time even before the expiry job runs', function () {
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated();
    $this->travel(11)->minutes();

    book($this, User::factory()->create(), $this->pro, '2027-03-02T02:00:00Z')->assertCreated();
});

it('never shows one client another client\'s appointment', function () {
    $id = book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->json('data.id');

    $this->actingAs(User::factory()->create(), 'sanctum')->getJson("/api/v1/appointments/{$id}")->assertNotFound();
    $this->postJson("/api/v1/appointments/{$id}/cancel", [], ['Idempotency-Key' => idempotencyKey()])->assertNotFound();
});

it('shows the professional their schedule', function () {
    book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->assertCreated();

    $this->actingAs($this->pro['user'], 'sanctum')->getJson('/api/v1/pro/appointments')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.client_id');
});

it('is enforced by the database itself on PostgreSQL (#6)', function () {
    $id = book($this, $this->client, $this->pro, '2027-03-02T02:00:00Z')->json('data.id');
    $row = (array) DB::table('appointments')->where('id', $id)->first();

    // Bypass all application checks: a raw overlapping insert must still fail.
    $clash = array_merge($row, [
        'id' => (string) Str::uuid(),
        'client_id' => User::factory()->create()->id,
        'starts_at' => '2027-03-02 02:30:00+00', 'ends_at' => '2027-03-02 03:30:00+00',
    ]);

    try {
        DB::table('appointments')->insert($clash);
        $this->fail('Overlapping insert was accepted.');
    } catch (QueryException $e) {
        expect($e->errorInfo[0])->toBe('23P01'); // exclusion_violation
    }
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'PostgreSQL exclusion constraint.');

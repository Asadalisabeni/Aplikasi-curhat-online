<?php

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow()); // Mon 2027-03-01 00:00Z = 07:00 WIB
    $this->pro = bookableProfessional($this);
});

function slotsFor($test, array $pro, string $from, string $to): array
{
    return $test->getJson('/api/v1/professionals/'.$pro['profile']->id.'/availability?'.http_build_query([
        'offering_id' => $pro['offering'], 'from' => $from, 'to' => $to,
    ]))->assertOk()->json('data.slots');
}

it('generates slots from weekly hours in the professional time zone', function () {
    // Tue 2 Mar, 09:00–17:00 WIB = 02:00–10:00Z; 60-minute video sessions on a 30-minute grid.
    $slots = slotsFor($this, $this->pro, '2027-03-02T00:00:00Z', '2027-03-02T23:59:00Z');

    expect($slots[0])->toBe('2027-03-02T02:00:00Z')
        ->and(end($slots))->toBe('2027-03-02T09:00:00Z')
        ->and($slots)->toHaveCount(15);
});

it('applies the minimum notice period', function () {
    // Now 07:00 WIB with 120 minutes notice: the first slot today is 09:00 WIB (02:00Z).
    $this->travelTo(marketplaceNow()->addHours(2)); // 09:00 WIB → earliest 11:00 WIB
    $slots = slotsFor($this, $this->pro, '2027-03-01T00:00:00Z', '2027-03-01T23:00:00Z');

    expect($slots[0])->toBe('2027-03-01T04:00:00Z');
});

it('excludes blocked periods', function () {
    $this->actingAs($this->pro['user'], 'sanctum')->postJson('/api/v1/pro/availability/exceptions', [
        'starts_at' => '2027-03-02T00:00:00Z', 'ends_at' => '2027-03-03T00:00:00Z', 'reason' => 'Cuti',
    ])->assertCreated();

    expect(slotsFor($this, $this->pro, '2027-03-02T00:00:00Z', '2027-03-02T23:59:00Z'))->toBe([]);
});

it('excludes booked time', function () {
    $client = User::factory()->create();
    $this->actingAs($client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $this->pro['profile']->id, 'offering_id' => $this->pro['offering'], 'starts_at' => '2027-03-02T03:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->assertCreated();

    $slots = slotsFor($this, $this->pro, '2027-03-02T00:00:00Z', '2027-03-02T23:59:00Z');
    expect($slots)->not->toContain('2027-03-02T02:30:00Z', '2027-03-02T03:00:00Z', '2027-03-02T03:30:00Z')
        ->toContain('2027-03-02T02:00:00Z', '2027-03-02T04:00:00Z');
});

it('rejects overlapping or reversed working hours', function () {
    $this->actingAs($this->pro['user'], 'sanctum')->putJson('/api/v1/pro/availability/rules', ['rules' => [
        ['weekday' => 1, 'start' => '09:00', 'end' => '12:00'],
        ['weekday' => 1, 'start' => '11:00', 'end' => '13:00'],
    ]])->assertStatus(422);
    $this->putJson('/api/v1/pro/availability/rules', ['rules' => [['weekday' => 1, 'start' => '12:00', 'end' => '09:00']]])->assertStatus(422);
    $this->putJson('/api/v1/pro/availability/rules', ['rules' => [['weekday' => 1, 'start' => '09:10', 'end' => '12:00']]])->assertStatus(422);
});

it('limits the query window and returns nothing for unbookable offerings', function () {
    $slots = slotsFor($this, $this->pro, '2027-03-01T00:00:00Z', '2027-12-01T00:00:00Z');
    expect(substr(end($slots), 0, 10))->toBeLessThanOrEqual('2027-04-01');

    $this->getJson('/api/v1/professionals/'.$this->pro['profile']->id.'/availability?offering_id='.Str::uuid().'&from=2027-03-02&to=2027-03-03')
        ->assertOk()->assertJsonPath('data.slots', []);
});

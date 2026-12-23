<?php

// Data subject rights (PRV-04/05, DL-007): export, and deletion with a grace period then anonymisation.

use App\Modules\Identity\Application\DataRights;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Notification\Models\UserNotification;
use App\Modules\Payment\Models\Order;
use App\Modules\Review\Models\Review;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

it('builds a machine-readable copy of the user\'s own data, downloadable only by them for 7 days', function () {
    $s = paidAppointment($this);
    $client = $s['client'];
    $id = $this->actingAs($client, 'sanctum')->postJson('/api/v1/me/data-exports')->assertStatus(202)->json('data.id');
    $this->actingAs($client, 'sanctum')->postJson('/api/v1/me/data-exports')->assertStatus(429);
    $this->artisan('outbox:relay')->assertSuccessful();

    Storage::disk('local')->assertExists("data-exports/{$id}.json.enc");
    expect(Storage::disk('local')->get("data-exports/{$id}.json.enc"))->not->toContain($client->email); // encrypted at rest

    $json = $this->actingAs($client, 'sanctum')->get("/api/v1/me/data-exports/{$id}/download")->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->json();
    expect($json['account']['email'])->toBe($client->email)
        ->and($json['appointments'][0]['id'])->toBe($s['appointment'])
        ->and($json['payments'][0]['reference'])->toBe($s['order']->reference)
        ->and($json)->toHaveKeys(['consents', 'reviews', 'notifications', 'not_included'])
        ->and(json_encode($json))->not->toContain($s['pro']['user']->email);

    $this->actingAs($s['pro']['user'], 'sanctum')->get("/api/v1/me/data-exports/{$id}/download")->assertNotFound();
    $this->travel(8)->days();
    app(DataRights::class)->expireExports();
    Storage::disk('local')->assertMissing("data-exports/{$id}.json.enc");
    $this->actingAs($client, 'sanctum')->get("/api/v1/me/data-exports/{$id}/download")->assertNotFound();
});

it('blocks deletion while appointments are upcoming, for professionals and staff, and on a wrong password', function () {
    $s = paidAppointment($this);
    $this->actingAs($s['client'], 'sanctum')->postJson('/api/v1/me/account-deletion', ['password' => 'correct-horse-battery'])
        ->assertStatus(409)->assertJsonCount(1, 'errors.blockers');
    $this->actingAs($s['pro']['user'], 'sanctum')->getJson('/api/v1/me/account-deletion')->assertOk()->assertJsonCount(1, 'data.blockers');

    $other = User::factory()->create();
    $this->actingAs($other, 'sanctum')->postJson('/api/v1/me/account-deletion', ['password' => 'wrong'])->assertStatus(401);
    $staff = User::factory()->create()->assignRole('moderator');
    $this->actingAs($staff, 'sanctum')->postJson('/api/v1/me/account-deletion', ['password' => 'correct-horse-battery'])->assertStatus(409);
});

it('closes the account at once, can be cancelled in the grace period, then anonymises and keeps what must be kept', function () {
    $s = paidAppointment($this);
    $client = $s['client'];
    $email = $client->email;
    completeSession($s);
    Review::query()->create(['appointment_id' => $s['appointment'], 'client_id' => $client->id, 'professional_id' => $s['pro']['profile']->id,
        'rating' => 5, 'comment' => 'Nama saya Budi, sangat membantu', 'status' => 'published']);
    $this->artisan('outbox:relay')->assertSuccessful();
    expect(UserNotification::query()->where('user_id', $client->id)->exists())->toBeTrue();

    // Request, then cancel.
    $this->actingAs($client, 'sanctum')->postJson('/api/v1/me/account-deletion', ['password' => 'correct-horse-battery'])->assertStatus(202);
    expect($client->fresh()->status)->toBe(UserStatus::PendingDeletion);
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'correct-horse-battery', 'device_name' => 'x'])->assertStatus(403);
    $this->postJson('/api/v1/auth/account-deletion/cancel', ['email' => $email, 'password' => 'wrong'])->assertStatus(202);
    expect($client->fresh()->status)->toBe(UserStatus::PendingDeletion);
    $this->postJson('/api/v1/auth/account-deletion/cancel', ['email' => $email, 'password' => 'correct-horse-battery'])->assertStatus(202);
    expect($client->fresh()->status)->toBe(UserStatus::Active);

    // Request again and let the grace period pass.
    $this->actingAs($client->fresh(), 'sanctum')->postJson('/api/v1/me/account-deletion', ['password' => 'correct-horse-battery'])->assertStatus(202);
    $this->artisan('outbox:relay')->assertSuccessful(); // the deletion notice still goes out by email
    expect(DB::table('notification_deliveries')->where('user_id', $client->id)->where('type', 'account.deletion_requested')->where('channel', 'email')->value('status'))->toBe('sent');
    $this->travel(13)->days();
    expect(app(DataRights::class)->processDueDeletions())->toBe(0);
    $this->travel(2)->days();
    expect(app(DataRights::class)->processDueDeletions())->toBe(1);

    $gone = User::query()->with('profile')->findOrFail($client->id);
    expect($gone->status)->toBe(UserStatus::Deleted)
        ->and($gone->email)->not->toBe($email)->and($gone->phone_e164)->toBeNull()
        ->and($gone->profile->display_name)->toBe('Deleted user')
        ->and(Review::query()->sole()->comment)->toBeNull()
        ->and(Review::query()->sole()->rating)->toBe(5)                          // anonymous rating stays
        ->and(UserNotification::query()->where('user_id', $client->id)->exists())->toBeFalse()
        ->and(Order::query()->where('client_id', $client->id)->exists())->toBeTrue(); // financial record retained

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'correct-horse-battery', 'device_name' => 'x'])->assertStatus(401);
});

<?php

// Critical business test #10: the user can take part in a consultation through the available methods.

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Consultation\Application\ConsultationRoom;
use App\Modules\Consultation\Events\MessageSent;
use App\Modules\Consultation\Models\ConnectionEvent;
use App\Modules\Consultation\Models\ConsultationMessage;
use App\Modules\Consultation\Models\ConsultationSession;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

/** @return array<string, mixed> */
function jwtClaims(string $token): array
{
    return json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
}

it('lets client and professional join a chat session and exchange messages (#10)', function () {
    ['pro' => $pro, 'client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T01:55:00Z');

    $this->actingAs($client, 'sanctum')->getJson(consultationUrl($a))->assertOk()
        ->assertJsonPath('data.status', 'ready')->assertJsonPath('data.can_join', true)
        ->assertJsonPath('data.role', 'client')
        ->assertJsonPath('data.counterpart_name', $pro['profile']->public_name);

    $this->postJson(consultationUrl($a, '/join'))->assertOk()
        ->assertJsonPath('data.status', 'open')->assertJsonPath('data.rtc', null);
    $this->actingAs($pro['user'], 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk()
        ->assertJsonPath('data.role', 'professional');

    expect(ConsultationSession::query()->count())->toBe(1)
        ->and($a->refresh()->status)->toBe(AppointmentStatus::InProgress)
        ->and(ConnectionEvent::query()->where('event', 'joined')->count())->toBe(2);

    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/messages'), [
        'client_message_id' => (string) Str::uuid(), 'body' => 'Halo, saya sudah masuk.',
    ])->assertCreated()->assertJsonPath('data.sender_role', 'client')->assertJsonPath('data.mine', true);
    $this->actingAs($pro['user'], 'sanctum')->postJson(consultationUrl($a, '/messages'), [
        'client_message_id' => (string) Str::uuid(), 'body' => 'Selamat pagi.',
    ])->assertCreated();

    $this->actingAs($client, 'sanctum')->getJson(consultationUrl($a, '/messages'))->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.body', 'Halo, saya sudah masuk.')
        ->assertJsonPath('data.1.sender_role', 'professional')
        ->assertJsonPath('data.1.mine', false)
        ->assertJsonMissingPath('data.0.sender_id');
    $first = (int) ConsultationMessage::query()->min('id');
    $this->getJson(consultationUrl($a, '/messages?after_id='.$first))->assertJsonCount(1, 'data');
});

it('stores message bodies encrypted and never audits their content', function () {
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk();
    $this->postJson(consultationUrl($a, '/messages'), [
        'client_message_id' => (string) Str::uuid(), 'body' => 'Saya merasa sangat cemas',
    ])->assertCreated();

    $raw = (string) DB::table('consultation_messages')->value('body');
    expect($raw)->not->toContain('cemas')
        ->and(AuditLog::query()->get()->toJson())->not->toContain('cemas');
});

it('does not create a second message when a send is retried', function () {
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk();

    $payload = ['client_message_id' => (string) Str::uuid(), 'body' => 'Pesan sekali saja'];
    $first = $this->postJson(consultationUrl($a, '/messages'), $payload)->assertCreated();
    $retry = $this->postJson(consultationUrl($a, '/messages'), $payload)->assertOk();

    expect($retry->json('data.id'))->toBe($first->json('data.id'))
        ->and(ConsultationMessage::query()->count())->toBe(1);
});

it('broadcasts new messages on the session private channel', function () {
    Event::fake([MessageSent::class]);
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $session = $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->json('data.session_id');
    $this->postJson(consultationUrl($a, '/messages'), ['client_message_id' => (string) Str::uuid(), 'body' => 'Halo'])->assertCreated();

    Event::assertDispatched(MessageSent::class, fn (MessageSent $e) => $e->sessionId === $session
        && $e->broadcastOn()->name === 'private-consultation.'.$session
        && ! array_key_exists('sender_id', $e->broadcastWith()));
});

it('authorizes the private channel only for the two participants', function () {
    ['pro' => $pro, 'client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $session = $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->json('data.session_id');

    $authorize = Broadcast::driver()->getChannels()->get('consultation.{sessionId}');
    expect($authorize($client, $session))->toBeTrue()
        ->and($authorize($pro['user'], $session))->toBeTrue()
        ->and($authorize(User::factory()->create(), $session))->toBeFalse()
        ->and($authorize(User::factory()->create()->assignRole('super_admin'), $session))->toBeFalse();
});

it('issues a video room token that identifies participants by role only (#10)', function () {
    fakeLiveKit();
    ['pro' => $pro, 'client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'video');
    $this->travelTo('2027-03-02T02:00:00Z');

    $res = $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk()
        ->assertJsonPath('data.rtc.provider', 'livekit')
        ->assertJsonPath('data.rtc.url', 'wss://rtc.test.invalid');
    $claims = jwtClaims($res->json('data.rtc.token'));

    expect($claims['iss'])->toBe('APItestkey')
        ->and($claims['sub'])->toBe('client')
        ->and($claims['video']['room'])->toBe($res->json('data.rtc.room'))
        ->and($claims['video']['canPublishSources'])->toBe(['camera', 'microphone'])
        ->and($claims['exp'])->toBe(strtotime('2027-03-02T03:15:00Z'))
        ->and(json_encode($claims))->not->toContain($client->id)->not->toContain((string) $client->email);

    $proClaims = jwtClaims($this->actingAs($pro['user'], 'sanctum')->postJson(consultationUrl($a, '/join'))->json('data.rtc.token'));
    expect($proClaims['sub'])->toBe('professional')->and($proClaims['video']['room'])->toBe($claims['video']['room']);
});

it('limits voice sessions to the microphone', function () {
    fakeLiveKit();
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'voice');
    $this->travelTo('2027-03-02T02:00:00Z');

    $token = $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk()->json('data.rtc.token');
    expect(jwtClaims($token)['video']['canPublishSources'])->toBe(['microphone']);
});

it('reports voice/video as unavailable when no RTC provider is configured', function () {
    config(['consultation.livekit.api_key' => null]);
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'video');
    $this->travelTo('2027-03-02T02:00:00Z');

    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))
        ->assertStatus(503)->assertJsonPath('type', config('app.url').'/problems/rtc-unavailable');
    expect(ConsultationSession::query()->count())->toBe(0);
});

it('opens the room only inside the session window', function () {
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');

    $this->travelTo('2027-03-02T01:49:00Z');
    $this->actingAs($client, 'sanctum')->getJson(consultationUrl($a))->assertJsonPath('data.status', 'upcoming')->assertJsonPath('data.can_join', false);
    $this->postJson(consultationUrl($a, '/join'))->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/outside-window');

    $this->travelTo('2027-03-02T02:45:00Z'); // 30-minute session + 15 minutes grace
    $this->postJson(consultationUrl($a, '/join'))->assertStatus(409);
});

it('refuses to open an unconfirmed (unpaid) appointment', function () {
    $pro = bookableProfessional($this);
    $client = User::factory()->create();
    $id = $this->actingAs($client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $pro['profile']->id, 'offering_id' => $pro['offering'], 'starts_at' => '2027-03-02T02:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->json('data.id');
    $this->travelTo('2027-03-02T02:00:00Z');

    $this->getJson('/api/v1/consultations/'.$id)->assertOk()->assertJsonPath('data.status', 'not_confirmed');
    $this->postJson('/api/v1/consultations/'.$id.'/join')->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/not-confirmed');
});

it('hides the session from everyone who is not a participant, staff included', function (string $role) {
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk();

    $outsider = User::factory()->create();
    if ($role !== 'client') {
        $outsider->assignRole($role);
    }
    $this->actingAs($outsider, 'sanctum');
    $this->getJson(consultationUrl($a))->assertNotFound();
    $this->postJson(consultationUrl($a, '/join'))->assertNotFound();
    $this->getJson(consultationUrl($a, '/messages'))->assertNotFound();
    $this->postJson(consultationUrl($a, '/messages'), ['client_message_id' => (string) Str::uuid(), 'body' => 'x'])->assertNotFound();
})->with(['client', 'admin', 'super_admin', 'customer_support', 'clinical_safety_officer']);

it('lets only the professional end the session, which completes the appointment', function () {
    ['pro' => $pro, 'client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk();

    $this->postJson(consultationUrl($a, '/end'))->assertForbidden();
    $this->actingAs($pro['user'], 'sanctum')->postJson(consultationUrl($a, '/end'), ['reason' => 'time_elapsed'])->assertUnprocessable();
    $this->postJson(consultationUrl($a, '/end'))->assertOk()->assertJsonPath('data.status', 'ended');
    $this->postJson(consultationUrl($a, '/end'))->assertOk(); // repeat is harmless

    expect($a->refresh()->status)->toBe(AppointmentStatus::Completed)
        ->and(AuditLog::query()->where('action', 'consultation.ended')->count())->toBe(1);

    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/messages'), [
        'client_message_id' => (string) Str::uuid(), 'body' => 'masih di sini?',
    ])->assertStatus(409);
    $this->postJson(consultationUrl($a, '/join'))->assertStatus(409)->assertJsonPath('type', config('app.url').'/problems/consultation-ended');
    $this->getJson(consultationUrl($a, '/messages'))->assertOk(); // history stays readable for participants
});

it('closes sessions whose window has elapsed', function () {
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'chat');
    $this->travelTo('2027-03-02T02:00:00Z');
    $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->assertOk();

    expect(app(ConsultationRoom::class)->closeElapsed())->toBe(0);
    $this->travelTo('2027-03-02T02:46:00Z');
    expect(app(ConsultationRoom::class)->closeElapsed())->toBe(1)
        ->and(ConsultationSession::query()->value('end_reason')?->value)->toBe('time_elapsed')
        ->and($a->refresh()->status)->toBe(AppointmentStatus::Completed);
});

it('records signed LiveKit presence events once and rejects unsigned ones', function () {
    fakeLiveKit();
    ['client' => $client, 'appointment' => $a] = confirmedConsultation($this, 'video');
    $this->travelTo('2027-03-02T02:00:00Z');
    $room = $this->actingAs($client, 'sanctum')->postJson(consultationUrl($a, '/join'))->json('data.rtc.room');

    $body = json_encode(['event' => 'participant_left', 'id' => 'EV_1', 'createdAt' => 1803866400,
        'room' => ['name' => $room], 'participant' => ['identity' => 'client']]);
    $send = fn (array $headers) => $this->call('POST', '/api/v1/rtc/livekit/webhook', [], [], [], $this->transformHeadersToServerVars($headers), $body);

    $send(['Content-Type' => 'application/webhook+json'])->assertUnauthorized();
    $send(array_merge(liveKitWebhookHeaders($body), ['Authorization' => liveKitWebhookHeaders('{"tampered":true}')['Authorization']]))->assertUnauthorized();
    $send(liveKitWebhookHeaders($body))->assertNoContent();
    $send(liveKitWebhookHeaders($body))->assertNoContent();

    expect(ConnectionEvent::query()->where('source', 'rtc')->where('event', 'left')->count())->toBe(1);
});

it('confirms appointments for testing only outside production', function () {
    $pro = bookableProfessional($this);
    $client = User::factory()->create();
    $id = $this->actingAs($client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $pro['profile']->id, 'offering_id' => $pro['offering'], 'starts_at' => '2027-03-02T02:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->json('data.id');

    $this->app['env'] = 'production';
    $this->artisan('booking:confirm-for-testing', ['appointment' => $id])->assertFailed();
    $this->app['env'] = 'testing';
    $this->artisan('booking:confirm-for-testing', ['appointment' => $id])->assertSuccessful();

    $this->getJson('/api/v1/appointments/'.$id)->assertJsonPath('data.status', 'confirmed');
    expect(AuditLog::query()->where('action', 'appointment.confirmed_for_testing')->count())->toBe(1);
});

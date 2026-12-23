<?php

// Notifications (9.1–9.5) and session reminders (5.7), DL-007.

use App\Filament\Admin\Resources\NotificationTemplates\NotificationTemplateResource;
use App\Modules\Booking\Application\AppointmentReminders;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Modules\Notification\Models\NotificationTemplate;
use App\Modules\Notification\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
});

function relay($test): void
{
    $test->artisan('outbox:relay')->assertSuccessful();
}

it('tells the client and the professional when a paid appointment is confirmed, in their own time zone', function () {
    $s = paidAppointment($this);
    relay($this);

    foreach ([$s['client'], $s['pro']['user']] as $user) {
        $n = UserNotification::query()->where('user_id', $user->id)->where('type', 'appointment.confirmed')->sole();
        expect($n->body)->toContain('09:00') // 02:00 UTC = 09:00 in Asia/Jakarta
            ->and($n->data)->toBe(['appointment_id' => $s['appointment']]);
    }
    expect(NotificationDelivery::query()->where('user_id', $s['client']->id)->where('type', 'appointment.confirmed')->pluck('status', 'channel')->all())
        ->toMatchArray(['in_app' => 'sent', 'email' => 'sent', 'push' => 'skipped']); // no push device registered
});

it('sends a notification at most once per event, user and channel', function () {
    $user = User::factory()->create();
    $notifier = app(Notifier::class);
    $notifier->notify($user->id, 'review.invite', 'same-event');
    $notifier->notify($user->id, 'review.invite', 'same-event');
    relay($this);
    relay($this);

    expect(UserNotification::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('sends push with generic text only, never the appointment time or any detail', function () {
    $s = paidAppointment($this);
    $this->actingAs($s['client'], 'sanctum')->postJson('/api/v1/me/push-devices', ['token' => str_repeat('a', 40), 'platform' => 'android'])->assertNoContent();
    $this->actingAs($s['client'], 'sanctum')->postJson('/api/v1/appointments/'.$s['appointment'].'/cancel', ['reason' => 'Berhalangan'], ['Idempotency-Key' => idempotencyKey()])->assertOk();
    relay($this);

    $push = NotificationDelivery::query()->where('user_id', $s['client']->id)->where('type', 'appointment.cancelled')->where('channel', 'push')->sole();
    expect($push->status)->toBe('sent')->and($push->detail)->toBe('log:1');
    foreach (NotificationTemplate::query()->where('channel', 'push')->get() as $t) {
        expect($t->title.$t->body)->not->toContain(':');
    }
});

it('keeps health words out of every default template (privacy §1)', function () {
    $words = ['kesehatan', 'mental', 'psikolog', 'psikiater', 'terapi', 'konseling', 'depresi', 'cemas',
        'health', 'therap', 'counsel', 'depress', 'anxiety', 'psych', 'clinic', 'klinis'];
    foreach (NotificationTemplate::query()->get() as $t) {
        foreach ($words as $w) {
            expect(mb_strtolower($t->title.' '.$t->body))->not->toContain($w);
        }
    }
});

it('rejects admin template changes that would leak details into push or add unknown placeholders', function () {
    $push = NotificationTemplate::query()->where('key', 'appointment.confirmed')->where('locale', 'id')->where('channel', 'push')->sole();
    $inApp = NotificationTemplate::query()->where('key', 'appointment.confirmed')->where('locale', 'id')->where('channel', 'in_app')->sole();

    expect(NotificationTemplateResource::check($push, 'Sesi Anda', 'Mulai :starts_at'))->not->toBeNull()
        ->and(NotificationTemplateResource::check($inApp, 'Terkonfirmasi', 'Halo :name, sesi :starts_at'))->toContain(':name')
        ->and(NotificationTemplateResource::check($inApp, 'Terkonfirmasi', 'Sesi Anda pada :starts_at siap.'))->toBeNull();

    if (DB::getDriverName() === 'pgsql') {
        expect(fn () => DB::transaction(fn () => DB::table('notification_templates')->where('id', $push->id)->update(['body' => 'Mulai :starts_at'])))
            ->toThrow(QueryException::class);
    }
});

it('sends nothing to suspended accounts', function () {
    $user = User::factory()->create(['status' => UserStatus::Suspended]);
    app(Notifier::class)->notify($user->id, 'review.invite', 'x');
    relay($this);

    expect(UserNotification::query()->count())->toBe(0)->and(NotificationDelivery::query()->count())->toBe(0);
});

it('lets users read only their own inbox', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    app(Notifier::class)->notify($a->id, 'review.invite', 'k1');
    relay($this);
    $id = UserNotification::query()->sole()->id;

    $this->actingAs($b, 'sanctum')->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($b, 'sanctum')->postJson("/api/v1/me/notifications/{$id}/read")->assertNoContent();
    expect(UserNotification::query()->find($id)->read_at)->toBeNull();

    $this->actingAs($a, 'sanctum')->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('unread', 1);
    $this->actingAs($a, 'sanctum')->postJson("/api/v1/me/notifications/{$id}/read")->assertNoContent();
    $this->actingAs($a, 'sanctum')->getJson('/api/v1/me/notifications')->assertJsonPath('unread', 0);
});

it('reminds both sides 24 hours, 1 hour and 10 minutes before, once each (5.7)', function () {
    $s = paidAppointment($this); // starts 2 Mar 2027 02:00 UTC
    $count = fn (string $type) => UserNotification::query()->where('type', $type)->count();

    foreach (['2027-03-01T02:00:00Z' => 'appointment.reminder_24h', '2027-03-02T01:00:00Z' => 'appointment.reminder_1h', '2027-03-02T01:50:00Z' => 'appointment.reminder_10m'] as $at => $type) {
        $this->travelTo(CarbonImmutable::parse($at));
        app(AppointmentReminders::class)->send();
        $this->travel(1)->minutes();
        app(AppointmentReminders::class)->send(); // the next scheduler run
        relay($this);
        expect($count($type))->toBe(2); // client + professional
    }
});

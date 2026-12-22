<?php

use App\Shared\Outbox\Outbox;
use App\Shared\Outbox\OutboxEvent;
use App\Shared\Outbox\OutboxHandlers;
use App\Shared\Outbox\RelayOutbox;

// The "must be inside a transaction" guard cannot be exercised here: RefreshDatabase wraps every test in one.

it('does not keep events from a rolled-back transaction', function () {
    try {
        DB::transaction(function () {
            app(Outbox::class)->record('booking.confirmed', ['appointment_id' => 'a1']);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(OutboxEvent::query()->count())->toBe(0);
});

it('delivers committed events exactly once per successful run', function () {
    $seen = [];
    app(OutboxHandlers::class)->register('booking.confirmed', function (array $p) use (&$seen) {
        $seen[] = $p['appointment_id'];
    });
    DB::transaction(fn () => app(Outbox::class)->record('booking.confirmed', ['appointment_id' => 'a1']));

    $this->artisan('outbox:relay')->assertSuccessful();
    $this->artisan('outbox:relay')->assertSuccessful();

    expect($seen)->toBe(['a1'])
        ->and(OutboxEvent::query()->first()->dispatched_at)->not->toBeNull();
});

it('retries failures with backoff and gives up after the maximum attempts', function () {
    app(OutboxHandlers::class)->register('flaky', fn () => throw new RuntimeException('down'));
    DB::transaction(fn () => app(Outbox::class)->record('flaky', []));

    $this->artisan('outbox:relay');
    $event = OutboxEvent::query()->first();
    expect($event->attempts)->toBe(1)
        ->and($event->available_at->isFuture())->toBeTrue()
        ->and($event->failed_at)->toBeNull();

    foreach (range(2, RelayOutbox::MAX_ATTEMPTS) as $_) {
        $this->travel(2)->hours();
        $this->artisan('outbox:relay');
    }

    expect(OutboxEvent::query()->first()->failed_at)->not->toBeNull();
});

it('treats unknown event types as failures instead of silently dropping them', function () {
    DB::transaction(fn () => app(Outbox::class)->record('nobody.listens', []));
    $this->artisan('outbox:relay');

    expect(OutboxEvent::query()->first()->last_error)->toContain('No outbox handler');
});

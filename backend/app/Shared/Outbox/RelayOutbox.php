<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RelayOutbox extends Command
{
    public const MAX_ATTEMPTS = 10;

    protected $signature = 'outbox:relay {--batch=100}';

    protected $description = 'Deliver pending transactional-outbox events (at-least-once, exponential backoff).';

    public function handle(OutboxHandlers $handlers): int
    {
        $delivered = 0;
        $failed = 0;

        $ids = OutboxEvent::query()
            ->whereNull('dispatched_at')->whereNull('failed_at')
            ->where('available_at', '<=', now())
            ->orderBy('available_at')
            ->limit((int) $this->option('batch'))
            ->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $handlers, &$delivered, &$failed): void {
                $query = OutboxEvent::query()->whereKey($id)->whereNull('dispatched_at')->whereNull('failed_at');
                // Parallel relays skip rows another worker already holds.
                $event = (DB::getDriverName() === 'pgsql' ? $query->lock('FOR UPDATE SKIP LOCKED') : $query->lockForUpdate())->first();

                if ($event === null) {
                    return;
                }

                $handler = $handlers->for($event->type);

                try {
                    if ($handler === null) {
                        throw new \RuntimeException("No outbox handler registered for [{$event->type}].");
                    }
                    $handler($event->payload);
                    $event->forceFill(['dispatched_at' => now(), 'attempts' => $event->attempts + 1, 'last_error' => null])->save();
                    $delivered++;
                } catch (Throwable $e) {
                    $attempts = $event->attempts + 1;
                    $event->forceFill([
                        'attempts' => $attempts,
                        'last_error' => mb_substr($e::class.': '.$e->getMessage(), 0, 1000),
                        'available_at' => now()->addSeconds(min(3600, 2 ** $attempts * 15)),
                        'failed_at' => $attempts >= self::MAX_ATTEMPTS ? now() : null,
                    ])->save();
                    $failed++;
                    Log::warning('Outbox delivery failed', ['outbox_id' => $event->id, 'type' => $event->type, 'attempts' => $attempts]);
                }
            });
        }

        $this->info("Delivered {$delivered}, failed {$failed}.");

        return self::SUCCESS;
    }
}

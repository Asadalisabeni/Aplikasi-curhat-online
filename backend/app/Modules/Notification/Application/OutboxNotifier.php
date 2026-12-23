<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application;

use App\Modules\Notification\Contracts\Notifier;
use App\Shared\Outbox\Outbox;
use Illuminate\Support\Facades\DB;

/** Records the request in the outbox so it is sent only if the causing transaction commits. */
final class OutboxNotifier implements Notifier
{
    public const OUTBOX_TYPE = 'notification.dispatch';

    public function __construct(private readonly Outbox $outbox) {}

    public function notify(string $userId, string $type, string $dedupeKey, array $params = [], array $data = []): void
    {
        DB::transaction(fn () => $this->outbox->record(self::OUTBOX_TYPE, [
            'user_id' => $userId, 'type' => $type, 'dedupe_key' => $dedupeKey, 'params' => $params, 'data' => $data,
        ]));
    }
}

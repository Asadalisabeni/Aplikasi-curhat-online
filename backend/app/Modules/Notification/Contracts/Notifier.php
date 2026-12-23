<?php

declare(strict_types=1);

namespace App\Modules\Notification\Contracts;

/**
 * Sends a templated notification to a user on every channel that has an active template.
 * Call it inside the transaction that caused the event: delivery happens after commit (outbox),
 * at most once per (dedupe key, user, channel). Params are only rendered into in-app and email text,
 * never into push text; never pass clinical content.
 */
interface Notifier
{
    /**
     * @param  array<string, scalar>  $params
     * @param  array<string, string>  $data  ids for deep links (in-app only)
     */
    public function notify(string $userId, string $type, string $dedupeKey, array $params = [], array $data = []): void;
}

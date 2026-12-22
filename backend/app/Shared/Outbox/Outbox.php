<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Transactional outbox: record side effects (notifications, ledger postings, webhooks) in the SAME
 * database transaction as the state change, so they are never lost or sent for a rolled-back change.
 * The relay (outbox:relay) delivers them afterwards with retries.
 *
 * Payloads must contain identifiers only — never message bodies, clinical content or secrets.
 */
final class Outbox
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(string $type, array $payload): OutboxEvent
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Outbox::record() must be called inside a database transaction.');
        }

        return OutboxEvent::query()->create([
            'type' => $type,
            'payload' => $payload,
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }
}

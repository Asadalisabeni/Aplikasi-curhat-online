<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

final readonly class JournalRequest
{
    /**
     * @param  string  $idempotencyKey  unique per business event (e.g. "capture:{paymentId}"); a repeat posts nothing
     * @param  list<JournalLine>  $lines
     */
    public function __construct(
        public string $type,
        public string $sourceType,
        public string $sourceId,
        public string $currency,
        public array $lines,
        public string $idempotencyKey,
        public ?string $actorId = null,
        public ?string $memo = null,
        public ?string $reversesPublicId = null,
    ) {}
}

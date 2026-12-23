<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

use App\Modules\Ledger\Domain\AccountCode;

/**
 * Immutable double-entry ledger. Journals always balance; nothing is updated or deleted — corrections
 * are new journals. All financial reports are computed from here.
 */
interface Ledger
{
    /** Posts the journal, or returns the existing one for the same idempotency key. Returns the journal public id. */
    public function post(JournalRequest $journal): string;

    /** Posts the mirror image of an existing journal (debits ↔ credits). Idempotent per original journal. */
    public function reverse(string $journalPublicId, string $type, ?string $actorId = null, ?string $memo = null): string;

    /** Balance on the account's normal side (credit accounts: credits − debits), in minor units. */
    public function balance(AccountCode $account, string $currency, ?string $ownerId = null): int;

    /**
     * Serialises money movement for one owner's accounts (row lock until the transaction ends), so balance
     * checks such as "enough available for a withdrawal" cannot race.
     */
    public function lockOwner(AccountCode $account, string $currency, ?string $ownerId = null): void;

    public function exists(string $idempotencyKey): bool;
}

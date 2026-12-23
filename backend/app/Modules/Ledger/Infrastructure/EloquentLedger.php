<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Infrastructure;

use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode;
use App\Modules\Ledger\Domain\NormalSide;
use App\Modules\Ledger\Models\LedgerAccount;
use App\Modules\Ledger\Models\LedgerEntry;
use App\Modules\Ledger\Models\LedgerJournal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class EloquentLedger implements Ledger
{
    public function post(JournalRequest $journal): string
    {
        $existing = LedgerJournal::query()->where('idempotency_key', $journal->idempotencyKey)->value('public_id');
        if ($existing !== null) {
            return $existing;
        }

        $lines = array_values(array_filter($journal->lines, fn (JournalLine $l) => ! $l->isZero()));
        $debit = array_sum(array_map(fn (JournalLine $l) => $l->debitMinor, $lines));
        $credit = array_sum(array_map(fn (JournalLine $l) => $l->creditMinor, $lines));
        if (count($lines) < 2 || $debit !== $credit || $debit === 0) {
            throw new InvalidArgumentException("Unbalanced journal {$journal->type}: debit {$debit}, credit {$credit}.");
        }
        if (strlen($journal->currency) !== 3) {
            throw new InvalidArgumentException('Currency must be an ISO 4217 code.');
        }

        try {
            // Savepoint: a concurrent duplicate must not abort the caller's transaction (PostgreSQL).
            return DB::transaction(function () use ($journal, $lines): string {
                $row = LedgerJournal::query()->create([
                    'public_id' => (string) Str::uuid(),
                    'type' => $journal->type,
                    'source_type' => $journal->sourceType,
                    'source_id' => $journal->sourceId,
                    'idempotency_key' => $journal->idempotencyKey,
                    'currency' => $journal->currency,
                    'posted_by' => $journal->actorId,
                    'memo' => $journal->memo,
                    'reverses_journal_id' => $journal->reversesPublicId === null ? null
                        : LedgerJournal::query()->where('public_id', $journal->reversesPublicId)->value('id'),
                    'posted_at' => now(),
                ]);
                foreach ($lines as $line) {
                    LedgerEntry::query()->create([
                        'journal_id' => $row->id,
                        'account_id' => $this->account($line->account, $journal->currency, $line->ownerId)->id,
                        'debit_minor' => $line->debitMinor,
                        'credit_minor' => $line->creditMinor,
                        'currency' => $journal->currency,
                    ]);
                }

                return $row->public_id;
            });
        } catch (UniqueConstraintViolationException) {
            return (string) LedgerJournal::query()->where('idempotency_key', $journal->idempotencyKey)->value('public_id');
        }
    }

    public function reverse(string $journalPublicId, string $type, ?string $actorId = null, ?string $memo = null): string
    {
        $original = LedgerJournal::query()->with('entries.account')->where('public_id', $journalPublicId)->firstOrFail();

        $lines = $original->entries->map(function (LedgerEntry $e): JournalLine {
            $code = AccountCode::from($e->account->code);
            $owner = $e->account->owner_id;

            return $e->debit_minor > 0
                ? JournalLine::credit($code, $e->debit_minor, $owner)
                : JournalLine::debit($code, $e->credit_minor, $owner);
        })->all();

        return $this->post(new JournalRequest(
            type: $type,
            sourceType: $original->source_type,
            sourceId: $original->source_id,
            currency: $original->currency,
            lines: array_values($lines),
            idempotencyKey: 'reverse:'.$original->public_id,
            actorId: $actorId,
            memo: $memo,
            reversesPublicId: $original->public_id,
        ));
    }

    public function balance(AccountCode $account, string $currency, ?string $ownerId = null): int
    {
        $id = LedgerAccount::query()->where('code', $account->value)->where('owner_key', $ownerId ?? '')
            ->where('currency', $currency)->value('id');
        if ($id === null) {
            return 0;
        }
        $row = DB::table('ledger_entries')->where('account_id', $id)
            ->selectRaw('COALESCE(SUM(debit_minor), 0) AS d, COALESCE(SUM(credit_minor), 0) AS c')->first();
        $d = (int) ($row->d ?? 0);
        $c = (int) ($row->c ?? 0);

        return $account->normalSide() === NormalSide::Debit ? $d - $c : $c - $d;
    }

    public function lockOwner(AccountCode $account, string $currency, ?string $ownerId = null): void
    {
        LedgerAccount::query()->whereKey($this->account($account, $currency, $ownerId)->id)->lockForUpdate()->first();
    }

    public function exists(string $idempotencyKey): bool
    {
        return LedgerJournal::query()->where('idempotency_key', $idempotencyKey)->exists();
    }

    private function account(AccountCode $code, string $currency, ?string $ownerId): LedgerAccount
    {
        $attributes = ['code' => $code->value, 'owner_key' => $ownerId ?? '', 'currency' => $currency];
        $found = LedgerAccount::query()->where($attributes)->first();
        if ($found !== null) {
            return $found;
        }
        try {
            return DB::transaction(fn () => LedgerAccount::query()->create($attributes + [
                'owner_type' => $ownerId === null ? null : 'professional',
                'owner_id' => $ownerId,
                'normal_side' => $code->normalSide()->value,
            ]));
        } catch (UniqueConstraintViolationException) {
            return LedgerAccount::query()->where($attributes)->firstOrFail();
        }
    }
}

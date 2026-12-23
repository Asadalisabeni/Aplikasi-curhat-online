<?php

use App\Modules\Ledger\Contracts\JournalLine;
use App\Modules\Ledger\Contracts\JournalRequest;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode as A;
use App\Modules\Ledger\Models\LedgerEntry;
use App\Modules\Ledger\Models\LedgerJournal;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function journal(string $key, int $amount = 1000, ?string $pro = null): JournalRequest
{
    $pro ??= (string) Str::uuid();

    return new JournalRequest('test', 'test', (string) Str::uuid(), 'IDR', [
        JournalLine::debit(A::GatewayClearing, $amount),
        JournalLine::credit(A::ProfessionalPending, $amount, $pro),
    ], $key);
}

it('posts a balanced journal once per idempotency key', function () {
    $ledger = app(Ledger::class);
    $first = $ledger->post(journal('k-1'));
    $again = $ledger->post(journal('k-1', 999999));

    expect($again)->toBe($first)
        ->and(LedgerJournal::query()->count())->toBe(1)
        ->and($ledger->balance(A::GatewayClearing, 'IDR'))->toBe(1000);
});

it('refuses unbalanced, empty or one-sided journals', function () {
    $ledger = app(Ledger::class);
    $pro = (string) Str::uuid();

    expect(fn () => $ledger->post(new JournalRequest('t', 't', 'x', 'IDR', [
        JournalLine::debit(A::GatewayClearing, 1000), JournalLine::credit(A::ProfessionalPending, 999, $pro),
    ], 'u-1')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $ledger->post(new JournalRequest('t', 't', 'x', 'IDR', [JournalLine::debit(A::GatewayClearing, 0), JournalLine::credit(A::CommissionRevenue, 0)], 'u-2')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => JournalLine::debit(A::GatewayClearing, -1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => JournalLine::credit(A::ProfessionalPending, 5))->toThrow(InvalidArgumentException::class); // needs an owner
});

it('reverses a journal with mirrored lines instead of deleting it', function () {
    $ledger = app(Ledger::class);
    $j = $ledger->post(journal('r-1'));
    $ledger->reverse($j, 'test_reversal');
    $ledger->reverse($j, 'test_reversal'); // idempotent

    expect(LedgerJournal::query()->count())->toBe(2)->and($ledger->balance(A::GatewayClearing, 'IDR'))->toBe(0);
});

it('refuses updates and deletes through the models', function () {
    app(Ledger::class)->post(journal('m-1'));
    $entry = LedgerEntry::query()->firstOrFail();

    expect(fn () => $entry->forceFill(['debit_minor' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(fn () => LedgerJournal::query()->firstOrFail()->delete())->toThrow(LogicException::class);
});

it('blocks changes and unbalanced journals at the database level on PostgreSQL', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL triggers');
    }
    app(Ledger::class)->post(journal('db-1'));

    expect(fn () => DB::transaction(fn () => DB::update('UPDATE ledger_entries SET debit_minor = debit_minor + 1')))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::delete('DELETE FROM ledger_journals')))->toThrow(QueryException::class);

    // A raw insert that skips the service and leaves the journal unbalanced fails at commit (deferred trigger).
    expect(function () {
        DB::transaction(function () {
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            $j = LedgerJournal::query()->firstOrFail();
            DB::table('ledger_entries')->insert(['journal_id' => $j->id, 'account_id' => LedgerEntry::query()->value('account_id'), 'debit_minor' => 5, 'credit_minor' => 0, 'currency' => 'IDR', 'created_at' => now()]);
        });
    })->toThrow(QueryException::class);
    expect(LedgerEntry::query()->count())->toBe(2);
});

<?php

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Audit\Infrastructure\HashChainAuditLogger;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\QueryException;

it('links entries into a verifiable hash chain', function () {
    $logger = app(AuditLogger::class);
    $logger->record('test.one', null, 'thing', '1', ['b' => 2, 'a' => 1]);
    $logger->record('test.two', null, 'thing', '2');

    $logs = AuditLog::query()->orderBy('id')->get();
    expect($logs[0]->prev_hash)->toBe(HashChainAuditLogger::GENESIS)
        ->and($logs[1]->prev_hash)->toBe($logs[0]->hash)
        ->and(HashChainAuditLogger::verifyChain())->toBeNull();
});

it('detects tampering', function () {
    $logger = app(AuditLogger::class);
    $logger->record('test.one');
    $logger->record('test.two');

    // Bypass the model guard the way an attacker with DB access would.
    DB::table('audit_logs')->where('action', 'test.one')->update(['action' => 'test.forged']);

    expect(HashChainAuditLogger::verifyChain())->toBe(AuditLog::query()->orderBy('id')->value('id'));
})->skip(fn () => DB::getDriverName() === 'pgsql', 'PostgreSQL trigger blocks the update itself (covered below).');

it('refuses updates and deletes through the model', function () {
    app(AuditLogger::class)->record('test.one');
    $log = AuditLog::query()->firstOrFail();

    expect(fn () => $log->update(['action' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('blocks raw updates at the database level on PostgreSQL', function () {
    app(AuditLogger::class)->record('test.one');

    expect(fn () => DB::table('audit_logs')->update(['action' => 'x']))->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'PostgreSQL only.');

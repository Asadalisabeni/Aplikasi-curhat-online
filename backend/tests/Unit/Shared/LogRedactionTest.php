<?php

use App\Shared\Logging\RedactSensitiveData;
use App\Shared\Logging\RedactSensitiveDataTap;
use Monolog\Level;
use Monolog\LogRecord;

it('masks sensitive keys recursively and keeps safe identifiers', function () {
    $out = RedactSensitiveData::scrub([
        'request_id' => 'r-1',
        'user_id' => 'u-1',
        'password' => 'hunter22',
        'refresh_token' => 'abc',
        'nested' => ['email' => 'a@b.co', 'phone_e164' => '+62812', 'date_of_birth' => '1990-01-01', 'ok' => 'fine'],
    ]);

    expect($out['request_id'])->toBe('r-1')
        ->and($out['user_id'])->toBe('u-1')
        ->and($out['password'])->toBe('[REDACTED]')
        ->and($out['refresh_token'])->toBe('[REDACTED]')
        ->and($out['nested']['email'])->toBe('[REDACTED]')
        ->and($out['nested']['phone_e164'])->toBe('[REDACTED]')
        ->and($out['nested']['date_of_birth'])->toBe('[REDACTED]')
        ->and($out['nested']['ok'])->toBe('fine');
});

it('masks emails, phone numbers and bearer tokens inside messages', function () {
    $record = new LogRecord(new DateTimeImmutable, 'app', Level::Info,
        'Login rina@example.com +62 812-3456-7890 with Bearer 12|abcDEF', ['detail' => 'sent to budi@example.com']);

    $out = (new RedactSensitiveData)($record);

    expect($out->message)->not->toContain('rina@example.com')
        ->and($out->message)->not->toContain('3456')
        ->and($out->message)->not->toContain('abcDEF')
        ->and($out->context['detail'])->not->toContain('budi@example.com');
});

it('is attached to the configured log channels', function () {
    expect(config('logging.channels.json.tap'))->toContain(RedactSensitiveDataTap::class)
        ->and(config('logging.channels.single.tap'))->toContain(RedactSensitiveDataTap::class)
        ->and(config('logging.channels.stderr.tap'))->toContain(RedactSensitiveDataTap::class);
});

it('redacts real log output end to end', function () {
    $path = storage_path('logs/redaction-test.log');
    @unlink($path);
    config(['logging.channels.redaction_test' => [
        'driver' => 'single', 'path' => $path, 'tap' => [RedactSensitiveDataTap::class],
    ]]);

    Log::channel('redaction_test')->info('User rina@example.com failed', ['password' => 'hunter22', 'request_id' => 'r-9']);

    $written = (string) file_get_contents($path);
    @unlink($path);
    expect($written)->not->toContain('rina@example.com')
        ->and($written)->not->toContain('hunter22')
        ->and($written)->toContain('r-9');
});

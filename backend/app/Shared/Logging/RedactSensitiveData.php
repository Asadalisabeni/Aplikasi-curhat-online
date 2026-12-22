<?php

declare(strict_types=1);

namespace App\Shared\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Monolog processor: masks personal and secret values in log context/extra, recursively, by key name,
 * and masks email addresses / bearer tokens inside messages. Logs must never carry PII or clinical data.
 */
final class RedactSensitiveData implements ProcessorInterface
{
    public const MASK = '[REDACTED]';

    /** Lower-case key fragments that are always masked. */
    private const KEYS = [
        'password', 'secret', 'token', 'authorization', 'cookie', 'code', 'otp',
        'email', 'phone', 'date_of_birth', 'dob', 'name', 'address', 'body', 'message_body',
        'note', 'card', 'account_number', 'iban', 'nik', 'ktp', 'passport', 'ip',
    ];

    /** Exact keys that look sensitive but are safe identifiers. */
    private const ALLOW = ['request_id', 'user_id', 'actor_id', 'outbox_id', 'family_id', 'type', 'attempts', 'status_code'];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::scrubString($record->message),
            context: self::scrub($record->context),
            extra: self::scrub($record->extra),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = self::scrub($value);
            } elseif (is_string($value)) {
                $data[$key] = self::scrubString($value);
            }
        }

        return $data;
    }

    public static function scrubString(string $value): string
    {
        $value = (string) preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', self::MASK, $value);
        $value = (string) preg_replace('/Bearer\s+[A-Za-z0-9|._\-]+/i', 'Bearer '.self::MASK, $value);

        return (string) preg_replace('/\+?\d[\d\s\-]{8,}\d/', self::MASK, $value);
    }

    private static function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        if (in_array($lower, self::ALLOW, true)) {
            return false;
        }
        foreach (self::KEYS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }
}

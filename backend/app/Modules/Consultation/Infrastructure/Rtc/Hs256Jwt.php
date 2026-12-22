<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Infrastructure\Rtc;

use JsonException;

/** Minimal HS256 JSON Web Token encode/verify (RFC 7519), enough for LiveKit tokens and webhooks. */
final class Hs256Jwt
{
    /** @param  array<string, mixed>  $claims */
    public static function encode(array $claims, string $secret): string
    {
        $header = self::b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = self::b64(json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $signature = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));

        return "$header.$payload.$signature";
    }

    /**
     * Returns the claims when the signature, algorithm and time window are valid; null otherwise.
     *
     * @return array<string, mixed>|null
     */
    public static function verify(string $token, string $secret, int $now, int $leewaySeconds = 30): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $payload, $signature] = $parts;

        $expected = self::b64(hash_hmac('sha256', "$header.$payload", $secret, true));
        if (! hash_equals($expected, $signature)) {
            return null;
        }

        try {
            $h = json_decode(self::unb64($header), true, 8, JSON_THROW_ON_ERROR);
            $claims = json_decode(self::unb64($payload), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (! is_array($h) || ($h['alg'] ?? null) !== 'HS256' || ! is_array($claims)) {
            return null;
        }
        if (isset($claims['exp']) && $now > (int) $claims['exp'] + $leewaySeconds) {
            return null;
        }
        if (isset($claims['nbf']) && $now < (int) $claims['nbf'] - $leewaySeconds) {
            return null;
        }

        /** @var array<string, mixed> $claims */
        return $claims;
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}

<?php

declare(strict_types=1);

namespace App\Shared\Crypto;

use InvalidArgumentException;
use RuntimeException;

/**
 * Holds the data keys of every data class. Separate keys per class limit the blast radius of a key
 * leak and allow crypto-shredding of one class.
 */
final class KeyRing
{
    /** @var array<string, array{current: string, keys: array<string, string>}> */
    private array $rings = [];

    /**
     * @param  array<string, string|null>  $config  class => "id:base64,id:base64"
     */
    public function __construct(array $config, string $appKey, bool $isProduction)
    {
        foreach ($config as $class => $spec) {
            $this->rings[$class] = $spec !== null && $spec !== ''
                ? self::parse($class, $spec)
                : self::fallback($class, $appKey, $isProduction);
        }
    }

    /** @return array{0: string, 1: string} [keyId, key] */
    public function current(string $class): array
    {
        $ring = $this->ring($class);

        return [$ring['current'], $ring['keys'][$ring['current']]];
    }

    public function get(string $class, string $keyId): string
    {
        return $this->ring($class)['keys'][$keyId]
            ?? throw new RuntimeException("Unknown key [{$keyId}] for data class [{$class}].");
    }

    /** @return array{current: string, keys: array<string, string>} */
    private function ring(string $class): array
    {
        return $this->rings[$class] ?? throw new InvalidArgumentException("Unknown data class [{$class}].");
    }

    /** @return array{current: string, keys: array<string, string>} */
    private static function parse(string $class, string $spec): array
    {
        $keys = [];
        foreach (explode(',', $spec) as $entry) {
            [$id, $b64] = array_pad(explode(':', trim($entry), 2), 2, '');
            $key = base64_decode($b64, true);
            if ($id === '' || preg_match('/^[A-Za-z0-9_\-]{1,16}$/', $id) !== 1 || $key === false || strlen($key) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
                throw new InvalidArgumentException("Invalid key entry for data class [{$class}].");
            }
            $keys[$id] = $key;
        }

        return ['current' => (string) array_key_first($keys), 'keys' => $keys];
    }

    /** @return array{current: string, keys: array<string, string>} */
    private static function fallback(string $class, string $appKey, bool $isProduction): array
    {
        if ($isProduction) {
            throw new RuntimeException("Missing field encryption keys for data class [{$class}] in production.");
        }
        $raw = str_starts_with($appKey, 'base64:') ? (string) base64_decode(substr($appKey, 7)) : $appKey;

        return ['current' => 'dev', 'keys' => ['dev' => hash_hkdf('sha256', $raw, 32, "field-encryption:{$class}")]];
    }
}

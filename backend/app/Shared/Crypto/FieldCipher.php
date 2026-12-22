<?php

declare(strict_types=1);

namespace App\Shared\Crypto;

use RuntimeException;

/**
 * Authenticated field encryption (XChaCha20-Poly1305, libsodium).
 *
 * Ciphertext format: "fe1:<keyId>:<base64url(nonce || ciphertext)>".
 * The data class is bound as associated data, so a ciphertext copied into a column of another class
 * (e.g. clinical → personal) fails to decrypt.
 */
final class FieldCipher
{
    private const PREFIX = 'fe1';

    public function __construct(private readonly KeyRing $keys) {}

    public function encrypt(string $class, string $plaintext): string
    {
        [$keyId, $key] = $this->keys->current($class);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $class, $nonce, $key);

        return self::PREFIX.':'.$keyId.':'.sodium_bin2base64($nonce.$cipher, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    public function decrypt(string $class, string $payload): string
    {
        $parts = explode(':', $payload, 3);
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            throw new RuntimeException('Malformed encrypted field.');
        }
        [, $keyId, $b64] = $parts;

        try {
            $bin = sodium_base642bin($b64, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            throw new RuntimeException('Malformed encrypted field.');
        }
        $nonceLen = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($bin, $nonceLen), $class, substr($bin, 0, $nonceLen), $this->keys->get($class, $keyId),
        );

        if ($plain === false) {
            throw new RuntimeException('Encrypted field failed authentication.');
        }

        return $plain;
    }

    /** True when the value was encrypted with an older key and should be re-encrypted. */
    public function needsRotation(string $class, string $payload): bool
    {
        return explode(':', $payload, 3)[1] !== $this->keys->current($class)[0];
    }
}

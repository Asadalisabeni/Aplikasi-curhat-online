<?php

use App\Modules\Identity\Models\User;
use App\Shared\Crypto\FieldCipher;
use App\Shared\Crypto\KeyRing;

function ring(array $rings): FieldCipher
{
    return new FieldCipher(new KeyRing($rings, 'base64:'.base64_encode(str_repeat('k', 32)), false));
}

function newKey(): string
{
    return base64_encode(random_bytes(32));
}

it('round-trips and never stores plaintext', function () {
    $cipher = ring(['personal' => null]);
    $enc = $cipher->encrypt('personal', '1998-03-10');

    expect($enc)->toStartWith('fe1:dev:')->not->toContain('1998')
        ->and($cipher->decrypt('personal', $enc))->toBe('1998-03-10');
});

it('produces different ciphertexts for the same value (random nonce)', function () {
    $cipher = ring(['personal' => null]);

    expect($cipher->encrypt('personal', 'x'))->not->toBe($cipher->encrypt('personal', 'x'));
});

it('binds ciphertext to its data class', function () {
    $k = newKey();
    $cipher = ring(['personal' => "k1:{$k}", 'clinical' => "k1:{$k}"]); // even with identical key bytes
    $enc = $cipher->encrypt('clinical', 'note');

    expect(fn () => $cipher->decrypt('personal', $enc))->toThrow(RuntimeException::class);
});

it('detects tampering with the ciphertext', function () {
    $cipher = ring(['personal' => null]);
    $enc = $cipher->encrypt('personal', 'secret');

    // Flip one character in the middle: still valid base64, but authentication must fail.
    $i = intdiv(strlen($enc), 2) + 4;
    $tampered = substr_replace($enc, $enc[$i] === 'A' ? 'B' : 'A', $i, 1);
    expect(fn () => $cipher->decrypt('personal', $tampered))->toThrow(RuntimeException::class, 'failed authentication');

    // Broken encoding is reported the same way, not as a low-level error.
    expect(fn () => $cipher->decrypt('personal', $enc.'!!'))->toThrow(RuntimeException::class);
});

it('supports key rotation: old ciphertexts decrypt and are flagged for re-encryption', function () {
    $old = newKey();
    $new = newKey();
    $enc = ring(['personal' => "k1:{$old}"])->encrypt('personal', 'v');

    $after = ring(['personal' => "k2:{$new},k1:{$old}"]);

    expect($after->decrypt('personal', $enc))->toBe('v')
        ->and($after->needsRotation('personal', $enc))->toBeTrue()
        ->and($after->encrypt('personal', 'v'))->toStartWith('fe1:k2:');
});

it('refuses to run in production without configured keys', function () {
    expect(fn () => new KeyRing(['personal' => null], 'base64:'.base64_encode(str_repeat('k', 32)), true))
        ->toThrow(RuntimeException::class);
});

it('rejects malformed key configuration', function () {
    expect(fn () => ring(['personal' => 'k1:not-a-32-byte-key']))->toThrow(InvalidArgumentException::class);
});

it('encrypts the user date of birth with the personal key ring', function () {
    $user = User::factory()->create();
    $raw = DB::table('user_profiles')->where('user_id', $user->id)->value('date_of_birth');

    expect($raw)->toStartWith('fe1:')
        ->and(app(FieldCipher::class)->decrypt('personal', $raw))->toBe('1995-05-17');
});

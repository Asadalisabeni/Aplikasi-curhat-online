<?php

declare(strict_types=1);

namespace App\Shared\Crypto;

use Illuminate\Console\Command;

final class GenerateFieldKey extends Command
{
    protected $signature = 'crypto:generate-key {id=k1 : Key id to prefix}';

    protected $description = 'Print a new field-encryption key entry for a FIELD_KEYS_* variable (store it in the secret manager).';

    public function handle(): int
    {
        $this->line($this->argument('id').':'.base64_encode(sodium_crypto_aead_xchacha20poly1305_ietf_keygen()));

        return self::SUCCESS;
    }
}

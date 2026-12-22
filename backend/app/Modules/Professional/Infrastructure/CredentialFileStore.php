<?php

declare(strict_types=1);

namespace App\Modules\Professional\Infrastructure;

use App\Shared\Crypto\FieldCipher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Credential documents (licences, certificates) are encrypted by the application before they reach
 * storage, with the identity_docs key ring. Storage alone (disk, bucket, backup) never sees plaintext.
 */
final class CredentialFileStore
{
    public function __construct(private readonly FieldCipher $cipher) {}

    public function put(string $professionalId, UploadedFile $file): string
    {
        $path = 'credentials/'.$professionalId.'/'.Str::uuid()->toString().'.enc';
        Storage::disk($this->disk())->put($path, $this->cipher->encrypt('identity_docs', (string) $file->get()));

        return $path;
    }

    public function get(string $path): string
    {
        return $this->cipher->decrypt('identity_docs', (string) Storage::disk($this->disk())->get($path));
    }

    public function delete(string $path): void
    {
        Storage::disk($this->disk())->delete($path);
    }

    private function disk(): string
    {
        return (string) config('professional.credentials_disk', 'local');
    }
}

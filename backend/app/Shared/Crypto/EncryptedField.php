<?php

declare(strict_types=1);

namespace App\Shared\Crypto;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent cast: `'date_of_birth' => EncryptedField::class.':personal'`.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class EncryptedField implements CastsAttributes
{
    public function __construct(private readonly string $dataClass) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(FieldCipher::class)->decrypt($this->dataClass, (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(FieldCipher::class)->encrypt($this->dataClass, (string) $value);
    }
}

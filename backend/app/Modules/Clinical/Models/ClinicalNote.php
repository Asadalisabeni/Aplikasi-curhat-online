<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string $session_id
 * @property string $author_id
 * @property int $version
 * @property string $body
 * @property Carbon $created_at
 */
final class ClinicalNote extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['body' => EncryptedField::class.':clinical', 'version' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Clinical note versions are append-only.'));
        self::deleting(fn () => throw new LogicException('Clinical note versions are append-only.'));
    }
}

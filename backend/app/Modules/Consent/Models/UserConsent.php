<?php

declare(strict_types=1);

namespace App\Modules\Consent\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only consent history.
 */
final class UserConsent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Consent records are append-only.'));
        self::deleting(fn () => throw new LogicException('Consent records are append-only.'));
    }
}

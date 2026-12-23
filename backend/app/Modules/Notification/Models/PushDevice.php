<?php

declare(strict_types=1);

namespace App\Modules\Notification\Models;

use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $user_id
 * @property string $token_hash
 * @property string $token
 * @property string $platform
 * @property Carbon $last_seen_at
 */
final class PushDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => EncryptedField::class.':personal', 'last_seen_at' => 'datetime'];
    }
}

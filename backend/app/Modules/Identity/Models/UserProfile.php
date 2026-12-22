<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Model;

/**
 * Personal profile. Moves to the Profile module when that module is built.
 *
 * @property string $user_id
 * @property string $display_name
 * @property string|null $pseudonym
 * @property string $date_of_birth encrypted at rest (Y-m-d)
 */
final class UserProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['date_of_birth'];

    protected function casts(): array
    {
        return ['date_of_birth' => EncryptedField::class.':personal'];
    }
}

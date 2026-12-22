<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Models;

use App\Modules\Consultation\Domain\ParticipantRole;
use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property string $session_id
 * @property string $sender_id
 * @property ParticipantRole $sender_role
 * @property string $client_message_id
 * @property string $body
 * @property Carbon $created_at
 */
final class ConsultationMessage extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return [
            'sender_role' => ParticipantRole::class,
            'body' => EncryptedField::class.':messages',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Messages are never edited or deleted by the app (retention jobs use queries, not models).
        self::updating(fn () => throw new LogicException('Consultation messages are immutable.'));
        self::deleting(fn () => throw new LogicException('Consultation messages are immutable.'));
    }
}

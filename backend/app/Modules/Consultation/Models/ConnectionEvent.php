<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property string $session_id
 * @property string $participant_role
 * @property string $event
 * @property string $source
 */
final class ConnectionEvent extends Model
{
    public $timestamps = false;

    protected $table = 'session_connection_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Connection events are append-only.'));
        self::deleting(fn () => throw new LogicException('Connection events are append-only.'));
    }
}

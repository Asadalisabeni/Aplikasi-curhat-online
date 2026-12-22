<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property int $attempts
 * @property Carbon $available_at
 * @property Carbon|null $dispatched_at
 * @property Carbon|null $failed_at
 * @property string|null $last_error
 */
final class OutboxEvent extends Model
{
    use HasUuids;

    protected $table = 'outbox_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Shared\Idempotency;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $scope
 * @property string $key
 * @property string $request_hash
 * @property string $status processing|completed
 * @property int|null $response_status
 * @property string|null $response_body encrypted: responses may contain personal data
 * @property Carbon $expires_at
 */
final class IdempotencyKey extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['response_body' => 'encrypted', 'expires_at' => 'datetime', 'response_status' => 'integer'];
    }
}

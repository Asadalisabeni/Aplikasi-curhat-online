<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $status
 * @property string|null $file_path
 * @property Carbon|null $ready_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $downloaded_at
 * @property Carbon $created_at
 */
final class DataExportRequest extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'expires_at' => 'datetime', 'downloaded_at' => 'datetime'];
    }
}

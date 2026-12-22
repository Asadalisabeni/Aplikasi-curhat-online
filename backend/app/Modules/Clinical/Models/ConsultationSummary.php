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
 * @property string $body
 * @property Carbon|null $shared_at
 * @property Carbon $updated_at
 */
final class ConsultationSummary extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['body'];

    protected function casts(): array
    {
        return ['body' => EncryptedField::class.':clinical', 'shared_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $s): void {
            if ($s->getOriginal('shared_at') !== null) {
                throw new LogicException('A shared summary cannot be changed.');
            }
        });
        self::deleting(fn () => throw new LogicException('Summaries are not deleted by the app.'));
    }
}

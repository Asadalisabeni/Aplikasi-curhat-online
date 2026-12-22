<?php

declare(strict_types=1);

namespace App\Modules\Safety\Models;

use App\Modules\Safety\Domain\IncidentKind;
use App\Modules\Safety\Domain\IncidentStatus;
use App\Modules\Safety\Domain\Severity;
use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $id
 * @property string|null $session_id
 * @property string $reporter_id
 * @property string $reporter_role
 * @property IncidentKind $kind
 * @property Severity $severity
 * @property string $description
 * @property string|null $actions_taken
 * @property IncidentStatus $status
 * @property string|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 */
final class SafetyIncident extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['description', 'actions_taken'];

    protected function casts(): array
    {
        return [
            'kind' => IncidentKind::class,
            'severity' => Severity::class,
            'status' => IncidentStatus::class,
            'description' => EncryptedField::class.':clinical',
            'actions_taken' => EncryptedField::class.':clinical',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new LogicException('Safety incidents are never deleted by the app.'));
    }
}

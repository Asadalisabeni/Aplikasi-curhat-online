<?php

declare(strict_types=1);

namespace App\Modules\Professional\Models;

use App\Modules\Professional\Domain\CredentialStatus;
use App\Modules\Professional\Domain\CredentialType;
use App\Shared\Crypto\EncryptedField;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $professional_id
 * @property CredentialType $type
 * @property string $number encrypted at rest (identity_docs)
 * @property string $issuer
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property string|null $file_path encrypted bytes on the private disk
 * @property string|null $file_mime
 * @property int|null $file_size
 * @property CredentialStatus $status
 * @property-read ProfessionalProfile $professional
 */
final class ProfessionalCredential extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['number', 'file_path'];

    protected function casts(): array
    {
        return [
            'type' => CredentialType::class,
            'status' => CredentialStatus::class,
            'number' => EncryptedField::class.':identity_docs',
            'issued_on' => 'date',
            'expires_on' => 'date',
        ];
    }

    /** @return BelongsTo<ProfessionalProfile, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(ProfessionalProfile::class, 'professional_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->isPast();
    }

    /** Masked for display, e.g. "••••••4821". */
    public function maskedNumber(): string
    {
        return str_repeat('•', 6).mb_substr($this->number, -4);
    }
}

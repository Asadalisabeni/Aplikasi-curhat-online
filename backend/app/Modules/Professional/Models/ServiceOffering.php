<?php

declare(strict_types=1);

namespace App\Modules\Professional\Models;

use App\Modules\Professional\Domain\ConsultationMethod;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prices are integers in ISO 4217 minor units (IDR exponent 2: Rp150.000 = 15_000_000).
 *
 * @property string $id
 * @property string $professional_id
 * @property ConsultationMethod $method
 * @property int $duration_min
 * @property int $price_minor
 * @property string $currency
 * @property bool $active
 * @property-read ProfessionalProfile $professional
 */
final class ServiceOffering extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'method' => ConsultationMethod::class,
            'duration_min' => 'integer',
            'price_minor' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ProfessionalProfile, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(ProfessionalProfile::class, 'professional_id');
    }
}

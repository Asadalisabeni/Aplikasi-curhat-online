<?php

declare(strict_types=1);

namespace App\Modules\Professional\Models;

use App\Modules\Professional\Domain\VerificationStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $category_code
 * @property string $country_code
 * @property string $public_name
 * @property string|null $bio
 * @property int $years_experience
 * @property list<string> $languages
 * @property string $timezone
 * @property VerificationStatus $verification_status
 * @property bool $accepting_bookings
 * @property Carbon|null $submitted_at
 * @property Carbon|null $verified_at
 * @property Carbon $created_at
 * @property-read ProfessionalCategory $category
 * @property-read Collection<int, Specialization> $specializations
 * @property-read Collection<int, ProfessionalCredential> $credentials
 * @property-read Collection<int, ServiceOffering> $offerings
 * @property-read Collection<int, ProfessionalVerification> $verifications
 */
final class ProfessionalProfile extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'verification_status' => VerificationStatus::class,
            'accepting_bookings' => 'boolean',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'years_experience' => 'integer',
        ];
    }

    /** @return BelongsTo<ProfessionalCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProfessionalCategory::class, 'category_code', 'code');
    }

    /** @return BelongsToMany<Specialization, $this> */
    public function specializations(): BelongsToMany
    {
        return $this->belongsToMany(Specialization::class, 'professional_specializations', 'professional_id', 'specialization_code');
    }

    /** @return HasMany<ProfessionalCredential, $this> */
    public function credentials(): HasMany
    {
        return $this->hasMany(ProfessionalCredential::class, 'professional_id');
    }

    /** @return HasMany<ServiceOffering, $this> */
    public function offerings(): HasMany
    {
        return $this->hasMany(ServiceOffering::class, 'professional_id');
    }

    /** @return HasMany<ProfessionalVerification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(ProfessionalVerification::class, 'professional_id')->orderByDesc('id');
    }

    public function isBookable(): bool
    {
        return $this->verification_status === VerificationStatus::Verified && $this->accepting_bookings;
    }
}

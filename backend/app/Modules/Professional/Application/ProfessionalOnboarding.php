<?php

declare(strict_types=1);

namespace App\Modules\Professional\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Identity\Domain\RoleName;
use App\Modules\Professional\Domain\ConsultationMethod;
use App\Modules\Professional\Domain\CredentialStatus;
use App\Modules\Professional\Domain\CredentialType;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Infrastructure\CredentialFileStore;
use App\Modules\Professional\Models\ProfessionalCredential;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Models\ServiceOffering;
use App\Modules\Region\Contracts\CountryDirectory;
use App\Modules\Settings\Contracts\FeatureFlags;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Professional side of onboarding: application, credentials, offerings, submission, booking switch.
 * Every state change is audited. Verification decisions live in ProfessionalVerifier.
 */
final class ProfessionalOnboarding
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly CountryDirectory $countries,
        private readonly FeatureFlags $flags,
        private readonly CredentialFileStore $files,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{category: string, public_name: string, bio?: string|null, years_experience: int, languages: list<string>, specializations: list<string>, timezone?: string|null}  $data
     */
    public function apply(string $userId, array $data): ProfessionalProfile
    {
        $user = $this->users->find($userId) ?? throw new DomainProblem('not-found', __('problems.not_found'), 404);

        if (! $user->phoneVerified) {
            throw new DomainProblem('phone-verification-required', __('professional.phone_required'), 403);
        }
        if (ProfessionalProfile::query()->where('user_id', $userId)->exists()) {
            throw new DomainProblem('application-exists', __('professional.application_exists'), 409);
        }
        $country = $this->countries->findActive($user->countryCode)
            ?? throw new DomainProblem('country-not-supported', __('problems.country_unavailable'), 422);
        $this->assertCategoryOpen($data['category'], $country->code);

        return DB::transaction(function () use ($userId, $data, $country, $user): ProfessionalProfile {
            $profile = ProfessionalProfile::query()->create([
                'user_id' => $userId,
                'category_code' => $data['category'],
                'country_code' => $country->code,
                'public_name' => $data['public_name'],
                'bio' => $data['bio'] ?? null,
                'years_experience' => $data['years_experience'],
                'languages' => array_values(array_unique($data['languages'])),
                'timezone' => $data['timezone'] ?? $user->timezone,
                'verification_status' => VerificationStatus::Draft,
                'accepting_bookings' => false,
            ]);
            $profile->specializations()->sync($data['specializations']);

            $this->users->grantRole($userId, RoleName::Professional, $userId);
            $this->audit->record('professional.applied', $userId, 'professional', $profile->id, ['category' => $data['category']]);

            return $profile;
        });
    }

    /**
     * @param  array{category?: string, public_name?: string, bio?: string|null, years_experience?: int, languages?: list<string>, specializations?: list<string>, timezone?: string}  $data
     */
    public function update(ProfessionalProfile $profile, array $data): ProfessionalProfile
    {
        $this->assertEditable($profile);
        if (isset($data['category'])) {
            $this->assertCategoryOpen($data['category'], $profile->country_code);
        }

        DB::transaction(function () use ($profile, $data): void {
            $fields = array_intersect_key($data, array_flip(['public_name', 'bio', 'years_experience', 'timezone']));
            if (isset($data['category'])) {
                $fields['category_code'] = $data['category'];
            }
            if (isset($data['languages'])) {
                $fields['languages'] = array_values(array_unique($data['languages']));
            }
            $profile->fill($fields)->save();
            if (isset($data['specializations'])) {
                $profile->specializations()->sync($data['specializations']);
            }
            $this->audit->record('professional.application_updated', $profile->user_id, 'professional', $profile->id, [
                'fields' => array_keys($data),
            ]);
        });

        return $profile->refresh();
    }

    /**
     * @param  array{type: string, number: string, issuer: string, issued_on?: string|null, expires_on?: string|null}  $data
     */
    public function addCredential(ProfessionalProfile $profile, array $data, UploadedFile $file): ProfessionalCredential
    {
        $this->assertEditable($profile);
        if ($profile->credentials()->count() >= (int) config('professional.max_credentials')) {
            throw new DomainProblem('too-many-credentials', __('professional.too_many_credentials'), 422);
        }

        $path = $this->files->put($profile->id, $file);

        try {
            $credential = $profile->credentials()->create([
                'type' => CredentialType::from($data['type']),
                'number' => $data['number'],
                'issuer' => $data['issuer'],
                'issued_on' => $data['issued_on'] ?? null,
                'expires_on' => $data['expires_on'] ?? null,
                'file_path' => $path,
                'file_mime' => $file->getMimeType(),
                'file_size' => $file->getSize(),
                'status' => CredentialStatus::Pending,
            ]);
        } catch (\Throwable $e) {
            $this->files->delete($path);
            throw $e;
        }

        $this->audit->record('professional.credential_added', $profile->user_id, 'professional', $profile->id, [
            'credential_id' => $credential->id, 'type' => $data['type'],
        ]);

        return $credential;
    }

    public function removeCredential(ProfessionalProfile $profile, ProfessionalCredential $credential): void
    {
        $this->assertEditable($profile);
        $path = $credential->file_path;
        $credential->delete();
        if ($path !== null) {
            $this->files->delete($path);
        }
        $this->audit->record('professional.credential_removed', $profile->user_id, 'professional', $profile->id, [
            'credential_id' => $credential->id,
        ]);
    }

    /**
     * Replaces the active offering set. Offerings are never deleted (appointments reference them);
     * removed ones are deactivated. Prices of existing appointments are snapshotted, so changes only
     * affect new bookings.
     *
     * @param  list<array{method: string, duration_min: int, price_minor: int}>  $offerings
     */
    public function replaceOfferings(ProfessionalProfile $profile, array $offerings): void
    {
        $currency = $this->countries->findActive($profile->country_code)->currency
            ?? throw new DomainProblem('country-not-supported', __('problems.country_unavailable'), 422);

        foreach ($offerings as $o) {
            if (! $this->flags->enabled(ConsultationMethod::from($o['method'])->featureFlag(), $profile->country_code)) {
                throw new DomainProblem('method-unavailable', __('professional.method_unavailable'), 422);
            }
        }

        DB::transaction(function () use ($profile, $offerings, $currency): void {
            $keep = [];
            foreach ($offerings as $o) {
                $offering = ServiceOffering::query()->updateOrCreate(
                    ['professional_id' => $profile->id, 'method' => $o['method'], 'duration_min' => $o['duration_min']],
                    ['price_minor' => $o['price_minor'], 'currency' => $currency, 'active' => true],
                );
                $keep[] = $offering->id;
            }
            ServiceOffering::query()->where('professional_id', $profile->id)->whereNotIn('id', $keep)->update(['active' => false]);

            $this->audit->record('professional.offerings_changed', $profile->user_id, 'professional', $profile->id, [
                'offerings' => $offerings,
            ]);
        });
    }

    public function submit(ProfessionalProfile $profile): ProfessionalProfile
    {
        $this->assertEditable($profile);

        $errors = [];
        if ($profile->specializations()->count() === 0) {
            $errors['specializations'] = [__('professional.needs_specialization')];
        }
        $hasLicence = $profile->credentials()->where('type', CredentialType::PracticeLicense->value)->get()
            ->contains(fn (ProfessionalCredential $c) => ! $c->isExpired() && $c->status !== CredentialStatus::Rejected);
        if (! $hasLicence) {
            $errors['credentials'] = [__('professional.needs_licence')];
        }
        if (! $profile->offerings()->where('active', true)->exists()) {
            $errors['offerings'] = [__('professional.needs_offering')];
        }
        if ($errors !== []) {
            throw new DomainProblem('application-incomplete', __('professional.application_incomplete'), 422, errors: $errors);
        }

        DB::transaction(function () use ($profile): void {
            $profile->forceFill(['verification_status' => VerificationStatus::Submitted, 'submitted_at' => now()])->save();
            $profile->verifications()->create(['status' => VerificationStatus::Submitted, 'reviewer_id' => null]);
            $this->audit->record('professional.submitted', $profile->user_id, 'professional', $profile->id);
        });

        return $profile->refresh();
    }

    public function setAcceptingBookings(ProfessionalProfile $profile, bool $accepting): ProfessionalProfile
    {
        if ($accepting && $profile->verification_status !== VerificationStatus::Verified) {
            throw new DomainProblem('not-verified', __('professional.not_verified'), 409);
        }
        if ($accepting && ! $profile->offerings()->where('active', true)->exists()) {
            throw new DomainProblem('application-incomplete', __('professional.needs_offering'), 422);
        }

        $profile->forceFill(['accepting_bookings' => $accepting])->save();
        $this->audit->record('professional.accepting_changed', $profile->user_id, 'professional', $profile->id, ['accepting' => $accepting]);

        return $profile;
    }

    private function assertEditable(ProfessionalProfile $profile): void
    {
        if (! $profile->verification_status->isEditable()) {
            throw new DomainProblem('application-locked', __('professional.application_locked'), 409);
        }
    }

    private function assertCategoryOpen(string $category, string $country): void
    {
        if (! $this->flags->enabled('professional_category.'.$category, $country)) {
            throw new DomainProblem('category-unavailable', __('professional.category_unavailable'), 422);
        }
    }
}

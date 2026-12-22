<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Consent\Contracts\ConsentRegistry;
use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Domain\RoleName;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Region\Contracts\CountryDirectory;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Client self-registration.
 *
 * Privacy: the response never reveals whether an email already has an account (knowing that
 * someone uses a mental-health service is itself sensitive). Existing verified owners get a notice
 * email instead; an unverified pending account is overwritten, because only the mailbox owner can
 * complete verification.
 */
final class RegisterUser
{
    public function __construct(
        private readonly CountryDirectory $countries,
        private readonly ConsentRegistry $consents,
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{email: string, password: string, date_of_birth: string, country_code: string, locale: string, timezone: string, display_name: string, consents: list<string>}  $input
     */
    public function handle(array $input, ?string $ip, ?string $userAgent): void
    {
        $country = $this->countries->findActive($input['country_code'])
            ?? throw new DomainProblem('country-unavailable', __('problems.country_unavailable'), 422);

        $dob = CarbonImmutable::parse($input['date_of_birth'], $country->defaultTimezone)->startOfDay();
        $today = CarbonImmutable::now($country->defaultTimezone)->startOfDay();
        if ($dob->addYears($country->minimumAge)->greaterThan($today)) {
            throw new DomainProblem('underage', __('problems.underage', ['age' => $country->minimumAge]), 422);
        }

        $missing = $this->consents->missingRequired($country->code, $input['locale'], $input['consents']);
        if ($missing !== []) {
            throw new DomainProblem('consent-required', __('problems.consent_required'), 422, null, ['consents' => $missing]);
        }

        $email = User::normalizeEmail($input['email']);
        $existing = User::withTrashed()->where('email', $email)->first();

        if ($existing !== null && $existing->status !== UserStatus::PendingVerification) {
            Mail::raw(
                __('identity.duplicate_registration_message', [], $input['locale']),
                fn ($m) => $m->to($email)->subject(__('identity.duplicate_registration_subject', [], $input['locale'])),
            );
            $this->audit->record('auth.duplicate_registration_attempt', null, 'user', $existing->id);

            return;
        }

        $user = DB::transaction(function () use ($existing, $email, $input, $country, $dob, $ip, $userAgent): User {
            $user = $existing ?? new User;
            $user->fill([
                'email' => $email,
                'password' => $input['password'],
                'status' => UserStatus::PendingVerification,
                'country_code' => $country->code,
                'locale' => $input['locale'],
                'timezone' => $input['timezone'],
            ])->save();

            $user->profile()->updateOrCreate([], [
                'display_name' => $input['display_name'],
                'date_of_birth' => $dob->toDateString(),
            ]);
            $user->syncRoles([RoleName::Client->value]);

            $this->consents->record($user->id, $input['consents'], true, $ip, $userAgent);
            $this->audit->record('auth.registered', $user->id, 'user', $user->id);

            return $user;
        });

        try {
            $this->otp->send(OtpPurpose::EmailVerification, OtpChannel::Email, $user->email, $input['locale']);
        } catch (DomainProblem $e) {
            // Inside resend cooldown: the previous code is still valid; keep the response identical.
            if ($e->type !== 'otp-cooldown') {
                throw $e;
            }
        }
    }
}

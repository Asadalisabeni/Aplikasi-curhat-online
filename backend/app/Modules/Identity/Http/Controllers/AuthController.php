<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Application\OtpService;
use App\Modules\Identity\Application\RegisterUser;
use App\Modules\Identity\Application\TokenService;
use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Requests\ResetPasswordRequest;
use App\Modules\Identity\Http\Requests\VerifyRegistrationRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class AuthController
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    public function register(RegisterRequest $request, RegisterUser $register): JsonResponse
    {
        /** @var array{email: string, password: string, date_of_birth: string, country_code: string, locale: string, timezone: string, display_name: string, consents: list<string>} $data */
        $data = $request->validated();
        $register->handle($data, $request->ip(), $request->userAgent());

        return new JsonResponse(['status' => 'verification_sent'], 202);
    }

    public function verifyRegistration(VerifyRegistrationRequest $request): JsonResponse
    {
        $email = User::normalizeEmail($request->string('email')->value());

        if (! $this->otp->verify(OtpPurpose::EmailVerification, $email, $request->string('code')->value())) {
            throw new DomainProblem('otp-invalid', __('problems.otp_invalid'), 422);
        }

        $user = User::query()->where('email', $email)->firstOrFail();
        if ($user->status === UserStatus::PendingVerification) {
            $user->forceFill(['status' => UserStatus::Active, 'email_verified_at' => now()])->save();
            $this->audit->record('auth.email_verified', $user->id, 'user', $user->id);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $pair = $this->tokens->issue($user, $request->string('device_name')->value(), $request->ip(), $request->userAgent());

        return new JsonResponse(['data' => ['user' => new UserResource($user->load('profile')), 'tokens' => $pair->toArray()]], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', User::normalizeEmail($request->string('email')->value()))->first();

        // Constant-ish work whether or not the user exists.
        $passwordOk = Hash::check($request->string('password')->value(), $user->password ?? Hash::make('timing-equaliser'));

        if ($user === null || ! $passwordOk || $user->status === UserStatus::PendingVerification) {
            $this->audit->record('auth.login_failed', $user?->id, 'user', $user?->id);
            throw new DomainProblem('invalid-credentials', __('problems.invalid_credentials'), 401);
        }

        if (! $user->isActive()) {
            $this->audit->record('auth.login_blocked_inactive', $user->id, 'user', $user->id);
            throw new DomainProblem('account-inactive', __('problems.account_inactive'), 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $pair = $this->tokens->issue($user, $request->string('device_name')->value(), $request->ip(), $request->userAgent());
        $this->audit->record('auth.login', $user->id, 'user', $user->id, ['family_id' => $pair->familyId]);

        return new JsonResponse(['data' => ['user' => new UserResource($user->load('profile')), 'tokens' => $pair->toArray()]]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string', 'size:64']]);
        $pair = $this->tokens->rotate($data['refresh_token'], $request->ip(), $request->userAgent());

        return new JsonResponse(['data' => ['tokens' => $pair->toArray()]]);
    }

    public function logout(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken();
        $family = $this->tokens->familyOfAccessToken($current->getKey());

        if ($family !== null) {
            $this->tokens->revokeFamily($family, 'logout');
        }
        $current->delete();
        $this->audit->record('auth.logout', $user->id, 'user', $user->id, ['family_id' => $family]);

        return response()->noContent();
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']]);
        $user = User::query()->where('email', User::normalizeEmail($data['email']))->first();

        if ($user !== null && $user->isActive()) {
            try {
                $this->otp->send(OtpPurpose::PasswordReset, OtpChannel::Email, $user->email, $user->locale);
            } catch (DomainProblem $e) {
                if ($e->type !== 'otp-cooldown') {
                    throw $e;
                }
            }
        }

        // Identical response whether or not the account exists.
        return new JsonResponse(['status' => 'reset_code_sent_if_account_exists'], 202);
    }

    public function resetPassword(ResetPasswordRequest $request): Response
    {
        $email = User::normalizeEmail($request->string('email')->value());

        if (! $this->otp->verify(OtpPurpose::PasswordReset, $email, $request->string('code')->value())) {
            throw new DomainProblem('otp-invalid', __('problems.otp_invalid'), 422);
        }

        $user = User::query()->where('email', $email)->firstOrFail();

        DB::transaction(function () use ($user, $request): void {
            $user->forceFill(['password' => $request->string('password')->value()])->save();
            $this->tokens->revokeAllForUser($user, 'password_reset');
        });
        $this->audit->record('auth.password_reset', $user->id, 'user', $user->id);

        return response()->noContent();
    }
}

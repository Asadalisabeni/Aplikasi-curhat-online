<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Application\OtpService;
use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PhoneVerificationController
{
    public const E164 = 'regex:/^\+[1-9]\d{7,14}$/';

    public function __construct(private readonly OtpService $otp, private readonly AuditLogger $audit) {}

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', self::E164]]);
        /** @var User $user */
        $user = $request->user();

        $this->otp->send(OtpPurpose::PhoneVerification, OtpChannel::Sms, $data['phone'], $user->locale);

        return new JsonResponse(['status' => 'verification_sent'], 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', self::E164],
            'code' => ['required', 'string', 'digits:6'],
        ]);
        /** @var User $user */
        $user = $request->user();

        $takenByOther = User::query()->where('phone_e164', $data['phone'])->whereKeyNot($user->id)->exists();

        if (! $this->otp->verify(OtpPurpose::PhoneVerification, $data['phone'], $data['code']) || $takenByOther) {
            throw new DomainProblem('otp-invalid', __('problems.otp_invalid'), 422);
        }

        $user->forceFill(['phone_e164' => $data['phone'], 'phone_verified_at' => now()])->save();
        $this->audit->record('auth.phone_verified', $user->id, 'user', $user->id);

        return new JsonResponse(['data' => new UserResource($user->load('profile'))]);
    }
}

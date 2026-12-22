<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Identity\Contracts\OtpSender;
use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;
use App\Modules\Identity\Models\OtpChallenge;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;

final class OtpService
{
    public function __construct(private readonly OtpSender $sender) {}

    public static function destinationHash(string $destination): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($destination)), (string) config('app.key'));
    }

    /**
     * @throws DomainProblem when called again inside the resend cooldown
     */
    public function send(OtpPurpose $purpose, OtpChannel $channel, string $destination, string $locale): void
    {
        $hash = self::destinationHash($destination);
        $cooldown = (int) config('identity.otp.resend_cooldown_seconds');

        $recent = OtpChallenge::query()
            ->where('destination_hash', $hash)
            ->where('purpose', $purpose->value)
            ->where('created_at', '>', now()->subSeconds($cooldown))
            ->exists();

        if ($recent) {
            throw new DomainProblem('otp-cooldown', __('problems.otp_cooldown'), 429);
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($hash, $purpose, $channel, $code): void {
            // Only the newest code is valid.
            OtpChallenge::query()
                ->where('destination_hash', $hash)
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            OtpChallenge::query()->create([
                'destination_hash' => $hash,
                'purpose' => $purpose->value,
                'channel' => $channel->value,
                'code_hash' => $this->codeHash($hash, $code),
                'expires_at' => now()->addMinutes((int) config('identity.otp.ttl_minutes')),
                'created_at' => now(),
            ]);
        });

        $this->sender->send($channel, $destination, $code, $purpose, $locale);
    }

    /**
     * Consumes the code when correct. Returns false for wrong, expired, exhausted or missing codes.
     */
    public function verify(OtpPurpose $purpose, string $destination, string $code): bool
    {
        $hash = self::destinationHash($destination);

        return DB::transaction(function () use ($hash, $purpose, $code): bool {
            $challenge = OtpChallenge::query()
                ->where('destination_hash', $hash)
                ->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->expires_at->isPast()
                || $challenge->attempts >= (int) config('identity.otp.max_attempts')) {
                return false;
            }

            if (! hash_equals($challenge->code_hash, $this->codeHash($hash, $code))) {
                $challenge->increment('attempts');

                return false;
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            return true;
        });
    }

    private function codeHash(string $destinationHash, string $code): string
    {
        return hash_hmac('sha256', $destinationHash.'|'.$code, (string) config('app.key'));
    }
}

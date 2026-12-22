<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure;

use App\Modules\Identity\Contracts\OtpSender;
use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Email via the configured mailer (log/Mailpit locally); SMS is only written to the local log.
 * A real SMS/WhatsApp provider adapter must be bound before production (decision pending).
 */
final class DevelopmentOtpSender implements OtpSender
{
    public function send(OtpChannel $channel, string $destination, string $code, OtpPurpose $purpose, string $locale): void
    {
        if ($channel === OtpChannel::Email) {
            $body = __('identity.otp_message', ['code' => $code, 'minutes' => config('identity.otp.ttl_minutes')], $locale);
            Mail::raw($body, fn ($m) => $m->to($destination)->subject(__('identity.otp_subject', [], $locale)));

            return;
        }

        if (app()->isProduction()) {
            throw new RuntimeException('No SMS provider configured for production.');
        }

        Log::channel('single')->info('Development SMS OTP', ['purpose' => $purpose->value, 'code' => $code]);
    }
}

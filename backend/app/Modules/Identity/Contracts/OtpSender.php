<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;

/**
 * Delivers one-time codes. Messages must stay generic: no mention of mental health or consultation.
 */
interface OtpSender
{
    public function send(OtpChannel $channel, string $destination, string $code, OtpPurpose $purpose, string $locale): void;
}

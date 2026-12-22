<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Contracts\OtpSender;
use App\Modules\Identity\Domain\OtpChannel;
use App\Modules\Identity\Domain\OtpPurpose;

final class FakeOtpSender implements OtpSender
{
    /** @var list<array{channel: OtpChannel, destination: string, code: string, purpose: OtpPurpose}> */
    public array $sent = [];

    public function send(OtpChannel $channel, string $destination, string $code, OtpPurpose $purpose, string $locale): void
    {
        $this->sent[] = compact('channel', 'destination', 'code', 'purpose');
    }

    public function lastCodeFor(string $destination, OtpPurpose $purpose): ?string
    {
        foreach (array_reverse($this->sent) as $s) {
            if ($s['destination'] === $destination && $s['purpose'] === $purpose) {
                return $s['code'];
            }
        }

        return null;
    }
}

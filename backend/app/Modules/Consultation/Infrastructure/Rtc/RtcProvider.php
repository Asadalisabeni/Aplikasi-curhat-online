<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Infrastructure\Rtc;

use App\Modules\Consultation\Domain\ParticipantRole;
use Carbon\CarbonImmutable;

/** Voice/video vendor adapter (DL-004: LiveKit first, replaceable after the PoC). */
interface RtcProvider
{
    public function isConfigured(): bool;

    /**
     * Access for one participant to one room. The identity sent to the vendor is the role only,
     * never a user id, email or legal name.
     */
    public function grant(string $room, ParticipantRole $role, string $displayName, bool $video, CarbonImmutable $expiresAt): RtcGrant;
}

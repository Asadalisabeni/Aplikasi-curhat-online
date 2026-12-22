<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * What other modules may know about an account. No credentials, no personal profile data.
 */
final readonly class UserSummary
{
    public function __construct(
        public string $id,
        public bool $isActive,
        public string $countryCode,
        public string $timezone,
        public bool $emailVerified,
        public bool $phoneVerified,
        /** What other participants see: the pseudonym if set, else the display name. Never the legal name or email. */
        public ?string $displayName = null,
    ) {}
}

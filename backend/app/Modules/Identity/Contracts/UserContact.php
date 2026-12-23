<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Delivery details for notifications. Only the Notification module should need this. */
final readonly class UserContact
{
    public function __construct(
        public string $id,
        public string $email,
        public bool $emailVerified,
        public string $locale,
        public string $timezone,
        public bool $isActive,
        public bool $pendingDeletion = false,
    ) {}
}

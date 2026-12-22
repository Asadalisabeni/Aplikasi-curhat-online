<?php

declare(strict_types=1);

namespace App\Modules\Professional\Domain;

enum VerificationStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    /** The professional may still edit the application. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }
}

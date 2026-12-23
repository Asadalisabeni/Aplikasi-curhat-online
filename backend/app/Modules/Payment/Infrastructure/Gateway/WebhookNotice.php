<?php

declare(strict_types=1);

namespace App\Modules\Payment\Infrastructure\Gateway;

final readonly class WebhookNotice
{
    public const SESSION = 'session';

    public const REFUND = 'refund';

    /** @param  string  $eventKey  unique per delivery content, used to drop duplicates */
    public function __construct(
        public string $kind,
        public string $eventType,
        public string $eventKey,
        public string $ref,
        public ?string $referenceId = null,
        public ?string $status = null,
        public ?string $failureCode = null,
    ) {}
}

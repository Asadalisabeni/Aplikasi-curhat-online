<?php

declare(strict_types=1);

namespace App\Modules\Consent\Contracts;

final readonly class PolicyDocumentInfo
{
    public function __construct(
        public string $id,
        public string $type,
        public string $version,
        public string $title,
        public string $url,
        public bool $required,
    ) {}
}

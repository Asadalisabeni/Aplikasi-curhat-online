<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use RuntimeException;

/**
 * A business-rule failure rendered as RFC 9457 problem+json.
 *
 * $type is a short slug (e.g. "underage"); it is expanded to a URI by ProblemRenderer.
 */
class DomainProblem extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public readonly string $type,
        public readonly string $title,
        public readonly int $status = 422,
        ?string $detail = null,
        public readonly array $errors = [],
    ) {
        parent::__construct($detail ?? $title);
    }
}

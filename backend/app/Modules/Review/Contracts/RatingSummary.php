<?php

declare(strict_types=1);

namespace App\Modules\Review\Contracts;

final readonly class RatingSummary
{
    public function __construct(public int $count, public ?float $average) {}
}

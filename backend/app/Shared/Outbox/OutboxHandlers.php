<?php

declare(strict_types=1);

namespace App\Shared\Outbox;

use Closure;
use InvalidArgumentException;

/**
 * Registry: event type → handler. Modules register handlers in their service provider.
 * Handlers must be idempotent: delivery is at-least-once.
 */
final class OutboxHandlers
{
    /** @var array<string, Closure(array<string, mixed>): void> */
    private array $handlers = [];

    /**
     * @param  Closure(array<string, mixed>): void  $handler
     */
    public function register(string $type, Closure $handler): void
    {
        if (isset($this->handlers[$type])) {
            throw new InvalidArgumentException("Outbox handler for [{$type}] already registered.");
        }
        $this->handlers[$type] = $handler;
    }

    /** @return (Closure(array<string, mixed>): void)|null */
    public function for(string $type): ?Closure
    {
        return $this->handlers[$type] ?? null;
    }
}

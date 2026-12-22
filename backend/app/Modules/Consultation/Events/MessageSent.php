<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Delivered to both participants on the session's private channel (Reverb, TLS). */
final class MessageSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    /** @param  array<string, mixed>  $message */
    public function __construct(public readonly string $sessionId, public readonly array $message) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('consultation.'.$this->sessionId);
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->message;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class SessionEnded implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $sessionId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('consultation.'.$this->sessionId);
    }

    public function broadcastAs(): string
    {
        return 'session.ended';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['session_id' => $this->sessionId];
    }
}

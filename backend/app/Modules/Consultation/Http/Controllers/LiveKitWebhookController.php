<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Http\Controllers;

use App\Modules\Consultation\Domain\ParticipantRole;
use App\Modules\Consultation\Infrastructure\Rtc\LiveKitProvider;
use App\Modules\Consultation\Models\ConnectionEvent;
use App\Modules\Consultation\Models\ConsultationSession;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Presence events from LiveKit (join/leave), used for no-show and dispute handling. */
final class LiveKitWebhookController
{
    public function __invoke(Request $request, LiveKitProvider $livekit): Response
    {
        $event = $livekit->verifyWebhook($request->getContent(), $request->header('Authorization'));
        if ($event === null) {
            return new Response('', 401);
        }

        $kind = match ($event['event'] ?? null) {
            'participant_joined' => 'joined',
            'participant_left' => 'left',
            default => null,
        };
        $room = data_get($event, 'room.name');
        $role = ParticipantRole::tryFrom((string) data_get($event, 'participant.identity'));
        $session = is_string($room) ? ConsultationSession::query()->where('room_name', $room)->first() : null;

        // Acknowledge events we do not track so the provider does not retry them forever.
        if ($kind === null || $role === null || $session === null) {
            return new Response('', 204);
        }

        try {
            // Savepoint: on PostgreSQL a duplicate must not abort an enclosing transaction.
            DB::transaction(fn () => ConnectionEvent::query()->create([
                'session_id' => $session->id,
                'participant_role' => $role->value,
                'event' => $kind,
                'source' => 'rtc',
                'provider_event_id' => is_string($event['id'] ?? null) ? $event['id'] : null,
                'occurred_at' => isset($event['createdAt']) ? now()->setTimestamp((int) $event['createdAt']) : now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // Redelivered event: already recorded.
        }

        return new Response('', 204);
    }
}

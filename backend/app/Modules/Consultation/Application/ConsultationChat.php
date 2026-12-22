<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Application;

use App\Modules\Consultation\Events\MessageSent;
use App\Modules\Consultation\Http\Resources\MessageResource;
use App\Modules\Consultation\Models\ConsultationMessage;
use App\Modules\Consultation\Models\ConsultationSession;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Text chat inside a session. Bodies are encrypted at rest; nothing is logged or audited per message. */
final class ConsultationChat
{
    public function __construct(private readonly ConsultationRoom $room) {}

    /**
     * Retries with the same client_message_id return the stored message instead of a duplicate.
     *
     * @return array{0: ConsultationMessage, 1: bool} the message and whether it was created now
     */
    public function send(Participation $p, string $clientMessageId, string $body): array
    {
        $session = $this->room->session($p);
        if ($session === null || ! $session->isOpen() || ! $p->windowIsOpen()) {
            throw new DomainProblem('chat-closed', __('consultation.chat_closed'), 409);
        }

        $existing = $this->find($session, $p->userId, $clientMessageId);
        if ($existing !== null) {
            return [$existing, false];
        }

        try {
            $message = DB::transaction(function () use ($session, $p, $clientMessageId, $body): ConsultationMessage {
                $message = ConsultationMessage::query()->create([
                    'session_id' => $session->id,
                    'sender_id' => $p->userId,
                    'sender_role' => $p->role,
                    'client_message_id' => $clientMessageId,
                    'body' => $body,
                    'created_at' => now(),
                ]);
                event(new MessageSent($session->id, MessageResource::payload($message)));

                return $message;
            });
        } catch (UniqueConstraintViolationException) {
            return [$this->find($session, $p->userId, $clientMessageId) ?? throw new DomainProblem('conflict', __('problems.http_error'), 409), false];
        }

        return [$message, true];
    }

    /** @return Collection<int, ConsultationMessage> */
    public function history(Participation $p, int $afterId = 0, int $limit = 200): Collection
    {
        $session = $this->room->session($p);
        if ($session === null) {
            return new Collection;
        }

        return $session->messages()->where('id', '>', $afterId)->orderBy('id')->limit($limit)->get();
    }

    private function find(ConsultationSession $session, string $senderId, string $clientMessageId): ?ConsultationMessage
    {
        return ConsultationMessage::query()->where('session_id', $session->id)
            ->where('sender_id', $senderId)->where('client_message_id', $clientMessageId)->first();
    }
}

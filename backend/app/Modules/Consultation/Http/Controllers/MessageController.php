<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Http\Controllers;

use App\Modules\Consultation\Application\ConsultationAccess;
use App\Modules\Consultation\Application\ConsultationChat;
use App\Modules\Consultation\Http\Resources\MessageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MessageController
{
    public function __construct(private readonly ConsultationAccess $access, private readonly ConsultationChat $chat) {}

    /** Messages after `after_id` (oldest first). Participants can read the history after the session ends. */
    public function index(Request $request, string $appointmentId): AnonymousResourceCollection
    {
        $data = $request->validate(['after_id' => ['sometimes', 'integer', 'min:0']]);
        $p = $this->access->participation($appointmentId, (string) $request->user()?->getAuthIdentifier());

        return MessageResource::collection($this->chat->history($p, (int) ($data['after_id'] ?? 0)));
    }

    /** Send a message. `client_message_id` makes retries safe: the same id never creates a second message. */
    public function store(Request $request, string $appointmentId): JsonResponse
    {
        $data = $request->validate([
            'client_message_id' => ['required', 'uuid'],
            'body' => ['required', 'string', 'max:'.(int) config('consultation.message_max_chars', 4000)],
        ]);
        $p = $this->access->participation($appointmentId, (string) $request->user()?->getAuthIdentifier());
        [$message, $created] = $this->chat->send($p, $data['client_message_id'], $data['body']); // TrimStrings already rejects blank bodies

        return MessageResource::make($message)->response()->setStatusCode($created ? 201 : 200);
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Consultation\Http\Resources;

use App\Modules\Consultation\Models\ConsultationMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ConsultationMessage */
final class MessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return self::payload($this->resource) + [
            'mine' => $this->sender_id === $request->user()?->getAuthIdentifier(),
        ];
    }

    /**
     * Shape shared by the API and the broadcast event. Sender ids are never exposed, only roles.
     *
     * @return array<string, mixed>
     */
    public static function payload(ConsultationMessage $m): array
    {
        return [
            'id' => (string) $m->id,
            'client_message_id' => $m->client_message_id,
            'sender_role' => $m->sender_role->value,
            'body' => $m->body,
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Notification\Http\Controllers;

use App\Modules\Notification\Models\PushDevice;
use App\Modules\Notification\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class NotificationController
{
    /** The user's in-app notifications, newest first. */
    public function index(Request $request): JsonResponse
    {
        $uid = (string) $request->user()?->getAuthIdentifier();
        $page = UserNotification::query()->where('user_id', $uid)->orderByDesc('created_at')->orderByDesc('id')->paginate(30);

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (UserNotification $n) => [
                'id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'data' => $n->data ?? (object) [],
                'read_at' => $n->read_at?->toIso8601String(), 'created_at' => $n->created_at->toIso8601String(),
            ])->values(),
            'unread' => UserNotification::query()->where('user_id', $uid)->whereNull('read_at')->count(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function read(Request $request, string $notificationId): Response
    {
        UserNotification::query()->where('user_id', (string) $request->user()?->getAuthIdentifier())->whereKey($notificationId)
            ->whereNull('read_at')->update(['read_at' => now()]);

        return new Response('', 204);
    }

    public function readAll(Request $request): Response
    {
        UserNotification::query()->where('user_id', (string) $request->user()?->getAuthIdentifier())->whereNull('read_at')->update(['read_at' => now()]);

        return new Response('', 204);
    }

    /** Register this device's FCM token. A token moves to the latest user who registers it. */
    public function registerDevice(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:4096'], 'platform' => ['required', 'in:android,ios']]);
        $hash = hash('sha256', $data['token']);
        $device = PushDevice::query()->firstOrNew(['token_hash' => $hash]);
        $device->fill(['user_id' => (string) $request->user()?->getAuthIdentifier(), 'token' => $data['token'], 'platform' => $data['platform'], 'last_seen_at' => now()])->save();

        return new Response('', 204);
    }

    /** Remove this device's token (on logout or when notifications are turned off). */
    public function removeDevice(Request $request): Response
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:4096']]);
        PushDevice::query()->where('user_id', (string) $request->user()?->getAuthIdentifier())->where('token_hash', hash('sha256', $data['token']))->delete();

        return new Response('', 204);
    }
}

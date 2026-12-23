<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure;

use App\Modules\Notification\Models\PushDevice;
use App\Modules\Notification\Models\UserNotification;
use App\Shared\Privacy\PersonalDataContributor;

final class NotificationPersonalData implements PersonalDataContributor
{
    public function section(): string
    {
        return 'notifications';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        return [
            'inbox' => UserNotification::query()->where('user_id', $userId)->orderBy('created_at')->get()
                ->map(fn (UserNotification $n) => ['type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'created_at' => $n->created_at->toIso8601String()])->all(),
            'push_devices' => PushDevice::query()->where('user_id', $userId)->count(),
        ];
    }

    public function deletionBlockers(string $userId): array
    {
        return [];
    }

    public function erase(string $userId): void
    {
        UserNotification::query()->where('user_id', $userId)->delete();
        PushDevice::query()->where('user_id', $userId)->delete();
    }
}

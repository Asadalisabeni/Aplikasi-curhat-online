<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application;

use App\Modules\Identity\Contracts\UserContact;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Notification\Domain\Channel;
use App\Modules\Notification\Domain\TemplateText;
use App\Modules\Notification\Infrastructure\Push\PushGateway;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Modules\Notification\Models\NotificationTemplate;
use App\Modules\Notification\Models\PushDevice;
use App\Modules\Notification\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Outbox handler: renders the user's templates and delivers each channel once. A failing channel does not
 * stop the others; failures are recorded and logged without the message text.
 */
final class NotificationDispatcher
{
    public function __construct(private readonly UserDirectory $users, private readonly PushGateway $push) {}

    /** @param  array{user_id: string, type: string, dedupe_key: string, params?: array<string, scalar>, data?: array<string, string>}  $payload */
    public function dispatch(array $payload): void
    {
        $contact = $this->users->contact($payload['user_id']);
        // Suspended, banned or deleted accounts get nothing; one awaiting deletion only gets account notices.
        $accountNotice = $contact !== null && $contact->pendingDeletion && str_starts_with($payload['type'], 'account.');
        if ($contact === null || (! $contact->isActive && ! $accountNotice)) {
            return;
        }
        $params = $this->format($payload['params'] ?? [], $contact);

        foreach (Channel::cases() as $channel) {
            $template = $this->template($payload['type'], $contact->locale, $channel);
            if ($template === null) {
                continue;
            }
            if (! $this->claim($payload['dedupe_key'], $contact->id, $payload['type'], $channel)) {
                continue; // already handled
            }
            try {
                $status = match ($channel) {
                    Channel::InApp => $this->inApp($contact, $payload, $template, $params),
                    Channel::Email => $this->email($contact, $template, $params),
                    Channel::Push => $this->pushAll($contact, $template),
                };
            } catch (Throwable $e) {
                Log::warning('notification.failed', ['type' => $payload['type'], 'channel' => $channel->value, 'error' => $e::class]);
                $status = ['failed', $e::class];
            }
            NotificationDelivery::query()->where('dedupe_key', $payload['dedupe_key'])->where('user_id', $contact->id)
                ->where('channel', $channel->value)->update(['status' => $status[0], 'detail' => $status[1]]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, scalar>  $params
     * @return array{0: string, 1: string|null}
     */
    private function inApp(UserContact $contact, array $payload, NotificationTemplate $t, array $params): array
    {
        UserNotification::query()->create([
            'user_id' => $contact->id, 'type' => $payload['type'],
            'title' => TemplateText::render($t->title, $params), 'body' => TemplateText::render($t->body, $params),
            'data' => $payload['data'] ?? [], 'created_at' => now(),
        ]);

        return ['sent', null];
    }

    /**
     * @param  array<string, scalar>  $params
     * @return array{0: string, 1: string|null}
     */
    private function email(UserContact $contact, NotificationTemplate $t, array $params): array
    {
        if (! $contact->emailVerified) {
            return ['skipped', 'email_unverified'];
        }
        Mail::raw(TemplateText::render($t->body, $params), fn ($m) => $m->to($contact->email)->subject(TemplateText::render($t->title, $params)));

        return ['sent', null];
    }

    /** @return array{0: string, 1: string|null} */
    private function pushAll(UserContact $contact, NotificationTemplate $t): array
    {
        if (! TemplateText::allowedFor(Channel::Push, $t->title, $t->body)) {
            return ['skipped', 'template_not_generic'];
        }
        $devices = PushDevice::query()->where('user_id', $contact->id)->get();
        if ($devices->isEmpty()) {
            return ['skipped', 'no_device'];
        }
        foreach ($devices as $device) {
            if (! $this->push->send($device->token, $device->platform, $t->title, $t->body)) {
                $device->delete(); // token no longer valid
            }
        }

        return ['sent', $this->push->name().':'.$devices->count()];
    }

    private function template(string $type, string $locale, Channel $channel): ?NotificationTemplate
    {
        $base = NotificationTemplate::query()->where('key', $type)->where('channel', $channel->value)->where('active', true);

        return (clone $base)->where('locale', $locale)->first()
            ?? (clone $base)->where('locale', config('app.fallback_locale', 'id'))->first()
            ?? (clone $base)->first();
    }

    private function claim(string $key, string $userId, string $type, Channel $channel): bool
    {
        try {
            DB::transaction(fn () => NotificationDelivery::query()->create([
                'dedupe_key' => $key, 'user_id' => $userId, 'type' => $type, 'channel' => $channel, 'status' => 'pending', 'created_at' => now(),
            ]));

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /**
     * Times (params ending in "_at", ISO 8601) are shown in the user's own time zone.
     *
     * @param  array<string, scalar>  $params
     * @return array<string, scalar>
     */
    private function format(array $params, UserContact $contact): array
    {
        foreach ($params as $k => $v) {
            if (str_ends_with((string) $k, '_at') && is_string($v)) {
                $params[$k] = CarbonImmutable::parse($v)->setTimezone($contact->timezone)->locale($contact->locale)->translatedFormat('j M Y, H:i T');
            }
        }

        return $params;
    }
}

<?php

declare(strict_types=1);

namespace App\Modules\Notification;

use App\Modules\Notification\Application\NotificationDispatcher;
use App\Modules\Notification\Application\OutboxNotifier;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Notification\Infrastructure\NotificationPersonalData;
use App\Modules\Notification\Infrastructure\Push\FcmPushGateway;
use App\Modules\Notification\Infrastructure\Push\LogPushGateway;
use App\Modules\Notification\Infrastructure\Push\PushGateway;
use App\Modules\Notification\Models\NotificationTemplate;
use App\Modules\Notification\Policies\NotificationTemplatePolicy;
use App\Shared\Outbox\OutboxHandlers;
use App\Shared\Privacy\PersonalDataContributor;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

final class NotificationServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Notifier::class, OutboxNotifier::class);
        $this->app->singleton(PushGateway::class, function (): PushGateway {
            if (config('notifications.push_driver') !== 'fcm') {
                return new LogPushGateway;
            }
            $path = (string) config('notifications.firebase_credentials');
            $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            if (! is_array($json) || ! isset($json['project_id'], $json['client_email'], $json['private_key'])) {
                throw new RuntimeException('PUSH_DRIVER=fcm needs FIREBASE_CREDENTIALS pointing to a service account JSON file.');
            }

            return new FcmPushGateway(['project_id' => $json['project_id'], 'client_email' => $json['client_email'], 'private_key' => $json['private_key']]);
        });
    }

    protected function bootModule(): void
    {
        $this->app->tag([NotificationPersonalData::class], PersonalDataContributor::TAG);
        Gate::policy(NotificationTemplate::class, NotificationTemplatePolicy::class);
        $this->callAfterResolving(OutboxHandlers::class, function (OutboxHandlers $handlers): void {
            $handlers->register(OutboxNotifier::OUTBOX_TYPE, fn (array $payload) => app(NotificationDispatcher::class)->dispatch($payload));
        });
    }
}

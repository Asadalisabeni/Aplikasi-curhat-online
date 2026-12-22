<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Crypto\FieldCipher;
use App\Shared\Crypto\GenerateFieldKey;
use App\Shared\Crypto\KeyRing;
use App\Shared\Idempotency\EnsureIdempotency;
use App\Shared\Idempotency\IdempotencyKey;
use App\Shared\Outbox\Outbox;
use App\Shared\Outbox\OutboxHandlers;
use App\Shared\Outbox\RelayOutbox;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

/**
 * Cross-cutting infrastructure used by every module: idempotency, outbox, field encryption.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(KeyRing::class, fn ($app) => new KeyRing(
            (array) config('crypto.rings'),
            (string) config('app.key'),
            $app->isProduction(),
        ));
        $this->app->singleton(FieldCipher::class);
        $this->app->singleton(OutboxHandlers::class);
        $this->app->singleton(Outbox::class);
    }

    public function boot(Router $router): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $router->aliasMiddleware('idempotent', EnsureIdempotency::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutbox::class, GenerateFieldKey::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('outbox:relay')->everyMinute()->withoutOverlapping();
            $schedule->call(fn () => IdempotencyKey::query()->where('expires_at', '<', now())->delete())
                ->hourly()->name('idempotency:prune')->withoutOverlapping();
        });
    }
}

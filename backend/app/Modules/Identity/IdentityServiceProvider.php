<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Application\DataRights;
use App\Modules\Identity\Contracts\OtpSender;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Identity\Http\Middleware\EnsureUserIsActive;
use App\Modules\Identity\Infrastructure\DevelopmentOtpSender;
use App\Modules\Identity\Infrastructure\EloquentUserDirectory;
use App\Modules\Identity\Infrastructure\IdentityPersonalData;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use App\Shared\Outbox\OutboxHandlers;
use App\Shared\Privacy\PersonalDataContributor;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;

final class IdentityServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OtpSender::class, DevelopmentOtpSender::class);
        $this->app->bind(UserDirectory::class, EloquentUserDirectory::class);
    }

    protected function bootModule(): void
    {
        $this->app->tag([IdentityPersonalData::class], PersonalDataContributor::TAG);
        Gate::policy(User::class, UserPolicy::class);
        // Other modules protect routes with the alias, never by importing Identity\Http.
        $this->app->make(Router::class)->aliasMiddleware('active', EnsureUserIsActive::class);

        $email = fn (Request $r): string => mb_strtolower((string) $r->input('email'));

        RateLimiter::for('identity-login', fn (Request $r) => [
            Limit::perMinute(5)->by('login:'.$email($r).'|'.$r->ip()),
            Limit::perMinute(30)->by('login-ip:'.$r->ip()),
        ]);
        RateLimiter::for('identity-register', fn (Request $r) => Limit::perHour(10)->by('register:'.$r->ip()));
        RateLimiter::for('identity-otp', fn (Request $r) => [
            Limit::perMinute(5)->by('otp:'.($r->user()?->getAuthIdentifier() ?? $email($r)).'|'.$r->ip()),
            Limit::perHour(30)->by('otp-ip:'.$r->ip()),
        ]);
        $this->callAfterResolving(OutboxHandlers::class, function (OutboxHandlers $h): void {
            $h->register(DataRights::EXPORT_OUTBOX, fn (array $p) => app(DataRights::class)->buildExport((string) $p['request_id']));
        });
        $this->callAfterResolving(Schedule::class, function (Schedule $s): void {
            $s->call(fn () => app(DataRights::class)->processDueDeletions())->hourly()->name('privacy:process-deletions')->withoutOverlapping();
            $s->call(fn () => app(DataRights::class)->expireExports())->daily()->name('privacy:expire-exports');
        });
        RateLimiter::for('identity-refresh', fn (Request $r) => Limit::perMinute(30)->by('refresh:'.$r->ip()));
    }
}

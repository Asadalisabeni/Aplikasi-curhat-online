<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Modules\Identity\Contracts\OtpSender;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Identity\Http\Middleware\EnsureUserIsActive;
use App\Modules\Identity\Infrastructure\DevelopmentOtpSender;
use App\Modules\Identity\Infrastructure\EloquentUserDirectory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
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
        RateLimiter::for('identity-refresh', fn (Request $r) => Limit::perMinute(30)->by('refresh:'.$r->ip()));
    }
}

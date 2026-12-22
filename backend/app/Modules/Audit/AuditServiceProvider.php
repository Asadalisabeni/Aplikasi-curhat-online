<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Audit\Infrastructure\HashChainAuditLogger;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Policies\AuditLogPolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class AuditServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class, HashChainAuditLogger::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
    }
}

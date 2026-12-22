<?php

declare(strict_types=1);

namespace App\Modules\Audit;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Audit\Infrastructure\HashChainAuditLogger;
use App\Shared\Support\ModuleServiceProvider;

final class AuditServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class, HashChainAuditLogger::class);
    }
}

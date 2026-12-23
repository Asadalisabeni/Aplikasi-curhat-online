<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Infrastructure\EloquentLedger;
use App\Modules\Ledger\Models\LedgerAccount;
use App\Modules\Ledger\Policies\LedgerAccountPolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class LedgerServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Ledger::class, EloquentLedger::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(LedgerAccount::class, LedgerAccountPolicy::class);
    }
}

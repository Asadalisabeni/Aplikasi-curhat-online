<?php

declare(strict_types=1);

namespace App\Modules\Safety;

use App\Modules\Safety\Application\BreakGlassAccess;
use App\Modules\Safety\Contracts\BreakGlass;
use App\Modules\Safety\Models\BreakGlassGrant;
use App\Modules\Safety\Models\EmergencyResource;
use App\Modules\Safety\Models\SafetyIncident;
use App\Modules\Safety\Policies\BreakGlassGrantPolicy;
use App\Modules\Safety\Policies\EmergencyResourcePolicy;
use App\Modules\Safety\Policies\SafetyIncidentPolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class SafetyServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BreakGlass::class, BreakGlassAccess::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(SafetyIncident::class, SafetyIncidentPolicy::class);
        Gate::policy(EmergencyResource::class, EmergencyResourcePolicy::class);
        Gate::policy(BreakGlassGrant::class, BreakGlassGrantPolicy::class);
    }
}

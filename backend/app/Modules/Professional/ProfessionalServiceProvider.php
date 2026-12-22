<?php

declare(strict_types=1);

namespace App\Modules\Professional;

use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Modules\Professional\Infrastructure\EloquentProfessionalDirectory;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Policies\ProfessionalProfilePolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class ProfessionalServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ProfessionalDirectory::class, EloquentProfessionalDirectory::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(ProfessionalProfile::class, ProfessionalProfilePolicy::class);
    }
}

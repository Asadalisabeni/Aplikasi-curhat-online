<?php

declare(strict_types=1);

namespace App\Modules\Region;

use App\Modules\Region\Contracts\CountryDirectory;
use App\Modules\Region\Infrastructure\EloquentCountryDirectory;
use App\Shared\Support\ModuleServiceProvider;

final class RegionServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CountryDirectory::class, EloquentCountryDirectory::class);
    }
}

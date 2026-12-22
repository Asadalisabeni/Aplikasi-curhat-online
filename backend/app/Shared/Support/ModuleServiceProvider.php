<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Base provider for every module in app/Modules/*.
 *
 * Loads the module's migrations and, when present, its API routes under /api/v1.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $dir = dirname((new ReflectionClass(static::class))->getFileName());

        if (is_dir($dir.'/Database/Migrations')) {
            $this->loadMigrationsFrom($dir.'/Database/Migrations');
        }

        if (is_file($dir.'/Http/routes.php') && ! $this->app->routesAreCached()) {
            Route::prefix('api/v1')
                ->middleware('api')
                ->group($dir.'/Http/routes.php');
        }

        $this->bootModule();
    }

    protected function bootModule(): void
    {
        //
    }
}

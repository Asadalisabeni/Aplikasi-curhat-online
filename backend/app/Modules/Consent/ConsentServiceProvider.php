<?php

declare(strict_types=1);

namespace App\Modules\Consent;

use App\Modules\Consent\Contracts\ConsentRegistry;
use App\Modules\Consent\Infrastructure\ConsentPersonalData;
use App\Modules\Consent\Infrastructure\EloquentConsentRegistry;
use App\Shared\Privacy\PersonalDataContributor;
use App\Shared\Support\ModuleServiceProvider;

final class ConsentServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ConsentRegistry::class, EloquentConsentRegistry::class);
        $this->app->tag([ConsentPersonalData::class], PersonalDataContributor::TAG);
    }
}

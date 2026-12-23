<?php

declare(strict_types=1);

namespace App\Modules\Settings;

use App\Modules\Settings\Contracts\FeatureFlags;
use App\Modules\Settings\Contracts\Settings;
use App\Modules\Settings\Infrastructure\DatabaseFeatureFlags;
use App\Modules\Settings\Infrastructure\DatabaseSettings;
use App\Modules\Settings\Models\FeatureFlag;
use App\Modules\Settings\Models\SystemSetting;
use App\Modules\Settings\Policies\SettingPolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class SettingsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FeatureFlags::class, DatabaseFeatureFlags::class);
        $this->app->singleton(Settings::class, DatabaseSettings::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(SystemSetting::class, SettingPolicy::class);
        Gate::policy(FeatureFlag::class, SettingPolicy::class);
    }
}

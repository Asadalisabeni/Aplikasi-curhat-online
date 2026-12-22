<?php

use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Consent\ConsentServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Region\RegionServiceProvider;
use App\Modules\Settings\SettingsServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    AuditServiceProvider::class,
    RegionServiceProvider::class,
    ConsentServiceProvider::class,
    IdentityServiceProvider::class,
    SettingsServiceProvider::class,
    AdminPanelProvider::class,
];

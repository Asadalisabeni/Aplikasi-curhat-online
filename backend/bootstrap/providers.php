<?php

use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Consent\ConsentServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Region\RegionServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;

return [
    AppServiceProvider::class,
    AuditServiceProvider::class,
    RegionServiceProvider::class,
    ConsentServiceProvider::class,
    IdentityServiceProvider::class,
    AdminPanelProvider::class,
];

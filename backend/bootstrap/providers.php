<?php

use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Booking\BookingServiceProvider;
use App\Modules\Consent\ConsentServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Professional\ProfessionalServiceProvider;
use App\Modules\Region\RegionServiceProvider;
use App\Modules\Scheduling\SchedulingServiceProvider;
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
    ProfessionalServiceProvider::class,
    SchedulingServiceProvider::class,
    BookingServiceProvider::class,
    AdminPanelProvider::class,
];

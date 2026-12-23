<?php

use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Booking\BookingServiceProvider;
use App\Modules\Clinical\ClinicalServiceProvider;
use App\Modules\Consent\ConsentServiceProvider;
use App\Modules\Consultation\ConsultationServiceProvider;
use App\Modules\Content\ContentServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Ledger\LedgerServiceProvider;
use App\Modules\Notification\NotificationServiceProvider;
use App\Modules\Payment\PaymentServiceProvider;
use App\Modules\Professional\ProfessionalServiceProvider;
use App\Modules\Region\RegionServiceProvider;
use App\Modules\Review\ReviewServiceProvider;
use App\Modules\Safety\SafetyServiceProvider;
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
    ConsultationServiceProvider::class,
    ClinicalServiceProvider::class,
    SafetyServiceProvider::class,
    LedgerServiceProvider::class,
    PaymentServiceProvider::class,
    ReviewServiceProvider::class,
    NotificationServiceProvider::class,
    ContentServiceProvider::class,
    AdminPanelProvider::class,
];

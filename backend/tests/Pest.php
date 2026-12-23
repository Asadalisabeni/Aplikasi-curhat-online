<?php

use App\Modules\Consent\Database\Seeders\DraftPolicyDocumentSeeder;
use App\Modules\Content\Database\Seeders\ContentCategorySeeder;
use App\Modules\Identity\Contracts\OtpSender;
use App\Modules\Identity\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Notification\Database\Seeders\NotificationTemplateSeeder;
use App\Modules\Payment\Database\Seeders\DefaultCommissionSeeder;
use App\Modules\Professional\Database\Seeders\ProfessionalReferenceSeeder;
use App\Modules\Region\Database\Seeders\CountrySeeder;
use App\Modules\Settings\Database\Seeders\PlatformDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOtpSender;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed([CountrySeeder::class, RolesAndPermissionsSeeder::class, DraftPolicyDocumentSeeder::class, PlatformDefaultsSeeder::class, ProfessionalReferenceSeeder::class, DefaultCommissionSeeder::class, NotificationTemplateSeeder::class, ContentCategorySeeder::class]);
        $this->otp = new FakeOtpSender;
        $this->app->instance(OtpSender::class, $this->otp);
    })
    ->in('Feature', 'Unit');

pest()->extend(TestCase::class)->in('Architecture');

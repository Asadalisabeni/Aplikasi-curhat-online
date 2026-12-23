<?php

namespace Database\Seeders;

use App\Modules\Consent\Database\Seeders\DraftPolicyDocumentSeeder;
use App\Modules\Identity\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Payment\Database\Seeders\DefaultCommissionSeeder;
use App\Modules\Professional\Database\Seeders\ProfessionalReferenceSeeder;
use App\Modules\Region\Database\Seeders\CountrySeeder;
use App\Modules\Settings\Database\Seeders\PlatformDefaultsSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Reference data runs everywhere; placeholder documents never in production.
     */
    public function run(): void
    {
        $this->call([CountrySeeder::class, RolesAndPermissionsSeeder::class, PlatformDefaultsSeeder::class, ProfessionalReferenceSeeder::class, DefaultCommissionSeeder::class]);

        if (! app()->isProduction()) {
            $this->call(DraftPolicyDocumentSeeder::class);
        }
    }
}

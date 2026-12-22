<?php

declare(strict_types=1);

namespace App\Modules\Region\Database\Seeders;

use App\Modules\Region\Models\Country;
use Illuminate\Database\Seeder;

/**
 * Reference data, safe for every environment. MVP scope (DL-001): Indonesia only, 18+.
 */
final class CountrySeeder extends Seeder
{
    public function run(): void
    {
        Country::query()->updateOrCreate(['code' => 'ID'], [
            'name' => ['id' => 'Indonesia', 'en' => 'Indonesia'],
            'currency' => 'IDR',
            'default_locale' => 'id',
            'default_timezone' => 'Asia/Jakarta',
            'minimum_age' => 18,
            'is_active' => true,
        ]);
    }
}

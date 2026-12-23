<?php

declare(strict_types=1);

namespace App\Modules\Payment\Database\Seeders;

use App\Modules\Payment\Domain\Commission;
use App\Modules\Payment\Domain\CommissionRuleStatus;
use App\Modules\Payment\Models\CommissionRule;
use Illuminate\Database\Seeder;

/** Master prompt default: 10 % platform / 90 % professional for Indonesia. Changes go through four-eyes approval. */
final class DefaultCommissionSeeder extends Seeder
{
    public function run(): void
    {
        CommissionRule::query()->firstOrCreate(
            ['country_code' => 'ID', 'category_code' => null, 'status' => CommissionRuleStatus::Approved->value],
            [
                'commission_bps' => Commission::DEFAULT_BPS,
                'effective_from' => '2026-01-01 00:00:00+00',
                'reason' => 'Default from the approved master prompt (10:90)',
            ],
        );
    }
}

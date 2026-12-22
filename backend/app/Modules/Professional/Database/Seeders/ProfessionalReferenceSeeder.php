<?php

declare(strict_types=1);

namespace App\Modules\Professional\Database\Seeders;

use App\Modules\Professional\Models\ProfessionalCategory;
use App\Modules\Professional\Models\Specialization;
use Illuminate\Database\Seeder;

/**
 * Reference data (not demo data): safe in every environment. Whether a category accepts applications
 * is controlled by feature flags (professional_category.*), see DL-001.
 * Specialization list is an initial proposal pending Clinical Lead review.
 */
final class ProfessionalReferenceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['psychologist', 'Psikolog', 'Psychologist', 1],
            ['counselor', 'Konselor', 'Counselor', 2],
            ['psychiatrist', 'Psikiater', 'Psychiatrist', 3],
        ] as [$code, $id, $en, $sort]) {
            ProfessionalCategory::query()->updateOrCreate(['code' => $code], ['name_id' => $id, 'name_en' => $en, 'sort' => $sort]);
        }

        foreach ([
            ['anxiety', 'Kecemasan', 'Anxiety'],
            ['depression', 'Depresi', 'Depression'],
            ['stress_burnout', 'Stres & burnout', 'Stress & burnout'],
            ['relationships', 'Hubungan & pernikahan', 'Relationships & marriage'],
            ['family', 'Keluarga & pengasuhan', 'Family & parenting'],
            ['grief', 'Duka & kehilangan', 'Grief & loss'],
            ['trauma', 'Trauma', 'Trauma'],
            ['self_esteem', 'Harga diri', 'Self-esteem'],
            ['career_work', 'Karier & pekerjaan', 'Career & work'],
            ['sleep', 'Masalah tidur', 'Sleep problems'],
            ['addiction', 'Adiksi', 'Addiction'],
            ['lgbtq_affirming', 'Ramah LGBTQ+', 'LGBTQ+ affirming'],
        ] as [$code, $id, $en]) {
            Specialization::query()->updateOrCreate(['code' => $code], ['name_id' => $id, 'name_en' => $en]);
        }
    }
}

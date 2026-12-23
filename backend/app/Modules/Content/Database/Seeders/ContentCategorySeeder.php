<?php

declare(strict_types=1);

namespace App\Modules\Content\Database\Seeders;

use App\Modules\Content\Models\ContentCategory;
use Illuminate\Database\Seeder;

/** Starting categories (assumption; the content team may change them). Not health claims, just topics. */
final class ContentCategorySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['stress', 'Stres & kecemasan', 'Stress & anxiety'],
            ['relationships', 'Hubungan', 'Relationships'],
            ['work', 'Pekerjaan & studi', 'Work & study'],
            ['sleep', 'Tidur', 'Sleep'],
            ['self-care', 'Merawat diri', 'Self-care'],
            ['getting-help', 'Mencari bantuan', 'Getting help'],
        ];
        foreach ($rows as $i => [$slug, $id, $en]) {
            ContentCategory::query()->firstOrCreate(['slug' => $slug], ['names' => ['id' => $id, 'en' => $en], 'sort' => $i * 10]);
        }
    }
}

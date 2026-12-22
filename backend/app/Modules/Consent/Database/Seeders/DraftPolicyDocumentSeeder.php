<?php

declare(strict_types=1);

namespace App\Modules\Consent\Database\Seeders;

use App\Modules\Consent\Domain\PolicyType;
use App\Modules\Consent\Models\PolicyDocument;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Placeholder policy documents for local/staging only.
 * Real documents must be written and approved by legal counsel; this seeder refuses to run in production.
 */
final class DraftPolicyDocumentSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Draft policy documents must never be seeded in production.');
        }

        $titles = [
            'id' => [
                'terms' => 'Syarat & Ketentuan (DRAF — belum disahkan)',
                'privacy' => 'Kebijakan Privasi (DRAF — belum disahkan)',
                'health_data' => 'Persetujuan Pemrosesan Data Kesehatan (DRAF — belum disahkan)',
                'marketing' => 'Komunikasi Pemasaran (DRAF)',
            ],
            'en' => [
                'terms' => 'Terms of Service (DRAFT — not approved)',
                'privacy' => 'Privacy Policy (DRAFT — not approved)',
                'health_data' => 'Health Data Processing Consent (DRAFT — not approved)',
                'marketing' => 'Marketing Communications (DRAFT)',
            ],
        ];

        foreach ($titles as $locale => $byType) {
            foreach (PolicyType::cases() as $type) {
                PolicyDocument::query()->updateOrCreate(
                    ['type' => $type->value, 'country_code' => 'ID', 'locale' => $locale, 'version' => '0.1-draft'],
                    [
                        'title' => $byType[$type->value],
                        'url' => "https://example.invalid/policies/id/{$locale}/{$type->value}/0.1-draft",
                        'published_at' => now()->subDay(),
                    ],
                );
            }
        }
    }
}

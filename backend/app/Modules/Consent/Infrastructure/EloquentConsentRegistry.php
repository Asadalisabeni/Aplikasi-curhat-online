<?php

declare(strict_types=1);

namespace App\Modules\Consent\Infrastructure;

use App\Modules\Consent\Contracts\ConsentRegistry;
use App\Modules\Consent\Contracts\PolicyDocumentInfo;
use App\Modules\Consent\Domain\PolicyType;
use App\Modules\Consent\Models\PolicyDocument;
use App\Modules\Consent\Models\UserConsent;
use Illuminate\Support\Facades\DB;

final class EloquentConsentRegistry implements ConsentRegistry
{
    public function currentDocuments(string $countryCode, string $locale): array
    {
        $docs = [];

        foreach (PolicyType::cases() as $type) {
            $doc = PolicyDocument::query()
                ->where('type', $type->value)
                ->where('country_code', strtoupper($countryCode))
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now())
                ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
                ->orderByDesc('published_at')
                ->first();

            if ($doc !== null) {
                $docs[] = new PolicyDocumentInfo($doc->id, $doc->type, $doc->version, $doc->title, $doc->url, $type->isRequired());
            }
        }

        return $docs;
    }

    public function missingRequired(string $countryCode, string $locale, array $acceptedIds): array
    {
        $missing = [];
        $currentByType = [];
        foreach ($this->currentDocuments($countryCode, $locale) as $doc) {
            $currentByType[$doc->type] = $doc;
        }

        foreach (PolicyType::cases() as $type) {
            if (! $type->isRequired()) {
                continue;
            }
            $doc = $currentByType[$type->value] ?? null;
            if ($doc === null) {
                // Refuse registration rather than proceed without a published document.
                $missing[] = $type->value;

                continue;
            }
            // Same type in another locale of the same version also counts.
            $equivalentIds = PolicyDocument::query()
                ->where('type', $type->value)
                ->where('country_code', strtoupper($countryCode))
                ->where('version', $doc->version)
                ->pluck('id')
                ->all();
            if (array_intersect($equivalentIds, $acceptedIds) === []) {
                $missing[] = $type->value;
            }
        }

        return $missing;
    }

    public function record(string $userId, array $documentIds, bool $granted, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($userId, $documentIds, $granted, $ip, $userAgent): void {
            foreach (PolicyDocument::query()->whereIn('id', $documentIds)->get() as $doc) {
                UserConsent::query()->create([
                    'user_id' => $userId,
                    'policy_document_id' => $doc->id,
                    'purpose' => $doc->type,
                    'granted' => $granted,
                    'ip' => $ip,
                    'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                ]);
            }
        });
    }
}

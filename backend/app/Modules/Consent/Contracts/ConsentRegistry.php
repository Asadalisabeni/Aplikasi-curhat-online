<?php

declare(strict_types=1);

namespace App\Modules\Consent\Contracts;

interface ConsentRegistry
{
    /**
     * Current published documents for a country and locale (falls back to the country's other locales).
     *
     * @return list<PolicyDocumentInfo>
     */
    public function currentDocuments(string $countryCode, string $locale): array;

    /**
     * Ids of required current documents that are missing from $acceptedIds.
     *
     * @param  list<string>  $acceptedIds
     * @return list<string> missing policy types
     */
    public function missingRequired(string $countryCode, string $locale, array $acceptedIds): array;

    /**
     * Appends consent records. Never updates earlier records.
     *
     * @param  list<string>  $documentIds
     */
    public function record(string $userId, array $documentIds, bool $granted, ?string $ip, ?string $userAgent): void;
}

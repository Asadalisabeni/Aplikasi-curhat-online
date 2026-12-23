<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

/**
 * Each module that holds personal data implements this (PRV-04/05) and tags it with TAG, so the data
 * subject rights flows can reach every module without knowing their tables.
 */
interface PersonalDataContributor
{
    public const TAG = 'privacy.contributors';

    /** Section name in the export, e.g. "appointments". */
    public function section(): string;

    /**
     * Machine-readable copy of this user's data held by the module. Never other people's data.
     *
     * @return array<mixed>
     */
    public function export(string $userId): array;

    /** @return list<string> translated reasons why the account cannot be deleted right now */
    public function deletionBlockers(string $userId): array;

    /** Erase or anonymise what may be erased; data under a retention duty is kept (DL-007). */
    public function erase(string $userId): void;
}

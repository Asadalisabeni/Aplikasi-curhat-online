<?php

declare(strict_types=1);

namespace App\Modules\Consent\Infrastructure;

use App\Shared\Privacy\PersonalDataContributor;
use Illuminate\Support\Facades\DB;

/** Consent history is proof of what the user agreed to; it is exported and retained, never erased. */
final class ConsentPersonalData implements PersonalDataContributor
{
    public function section(): string
    {
        return 'consents';
    }

    /** @return array<mixed> */
    public function export(string $userId): array
    {
        return DB::table('user_consents')->where('user_id', $userId)->orderBy('created_at')->get(['purpose', 'granted', 'created_at'])
            ->map(fn ($r) => ['purpose' => $r->purpose, 'granted' => (bool) $r->granted, 'at' => $r->created_at])->all();
    }

    public function deletionBlockers(string $userId): array
    {
        return [];
    }

    public function erase(string $userId): void {}
}

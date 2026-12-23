<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AuditLogs\Pages;

use App\Filament\Admin\Resources\AuditLogs\AuditLogResource;
use App\Filament\Admin\Support\CsvExport;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Domain\Permission;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\ManageRecords;

final class ManageAuditLogs extends ManageRecords
{
    protected static string $resource = AuditLogResource::class;

    protected function getHeaderActions(): array
    {
        // Context is left out: it is for investigation in the panel, not for spreadsheets.
        return [CsvExport::action('audit-log',
            ['id', 'created_at', 'action', 'actor_id', 'subject_type', 'subject_id', 'request_id', 'hash'],
            fn (CarbonImmutable $from, CarbonImmutable $until) => AuditLog::query()->where('created_at', '>=', $from)->where('created_at', '<', $until)
                ->orderBy('id')->lazy(1000)->map(fn (AuditLog $a) => [
                    $a->id, $a->created_at->toIso8601String(), $a->action, $a->actor_id, $a->subject_type, $a->subject_id, $a->request_id, $a->hash,
                ]),
            Permission::AuditView)];
    }
}

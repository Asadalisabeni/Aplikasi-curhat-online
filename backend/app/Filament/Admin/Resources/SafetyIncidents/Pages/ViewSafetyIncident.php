<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SafetyIncidents\Pages;

use App\Filament\Admin\Resources\SafetyIncidents\SafetyIncidentResource;
use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Safety\Domain\IncidentStatus;
use Filament\Resources\Pages\ViewRecord;

final class ViewSafetyIncident extends ViewRecord
{
    protected static string $resource = SafetyIncidentResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        app(AuditLogger::class)->record('safety_incident.viewed', (string) auth()->id(), 'safety_incident', (string) $this->getRecord()->getKey());
    }

    protected function getHeaderActions(): array
    {
        return [
            SafetyIncidentResource::statusAction(IncidentStatus::InReview, 'Mulai tinjau'),
            SafetyIncidentResource::statusAction(IncidentStatus::Closed, 'Tutup'),
        ];
    }
}

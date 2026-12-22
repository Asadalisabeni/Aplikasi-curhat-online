<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Professionals\Pages;

use App\Filament\Admin\Resources\Professionals\ProfessionalResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewProfessional extends ViewRecord
{
    protected static string $resource = ProfessionalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ProfessionalResource::approveAction(),
            ProfessionalResource::rejectAction(),
            ProfessionalResource::suspendAction(),
            ProfessionalResource::downloadCredentialAction(),
        ];
    }
}

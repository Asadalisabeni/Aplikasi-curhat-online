<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Professionals\Pages;

use App\Filament\Admin\Resources\Professionals\ProfessionalResource;
use Filament\Resources\Pages\ListRecords;

final class ListProfessionals extends ListRecords
{
    protected static string $resource = ProfessionalResource::class;
}

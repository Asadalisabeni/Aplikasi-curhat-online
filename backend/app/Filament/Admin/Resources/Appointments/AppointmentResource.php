<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Appointments;

use App\Filament\Admin\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Admin\Support\CsvExport;
use App\Filament\Admin\Support\Rupiah;
use App\Modules\Booking\Domain\AppointmentStatus;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Bookings for operations and support (bookings.view): status and timing only. No client identity and no
 * cancellation text (clients may write health details there).
 */
final class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function getModelLabel(): string
    {
        return __('Janji temu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Janji temu');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('ID')->formatStateUsing(fn (string $state) => substr($state, 0, 8))->searchable(),
                TextColumn::make('professional_id')->label('Profesional')
                    ->formatStateUsing(fn (string $state) => app(ProfessionalDirectory::class)->publicNames([$state])[$state] ?? substr($state, 0, 8)),
                TextColumn::make('starts_at')->label('Mulai')->dateTime()->sortable(),
                TextColumn::make('method')->label('Metode'),
                TextColumn::make('duration_min')->label('Durasi')->suffix(' mnt'),
                TextColumn::make('price_minor')->label('Harga')->formatStateUsing(fn ($state, Appointment $record) => Rupiah::format($state, $record->currency)),
                TextColumn::make('status')->badge()->formatStateUsing(fn (AppointmentStatus $state) => $state->value),
                TextColumn::make('cancelled_at')->label('Dibatalkan')->dateTime()->placeholder('-'),
            ])
            ->defaultSort('starts_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(AppointmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all()),
            ]);
    }

    public static function exportAction(): Action
    {
        return CsvExport::action('appointments',
            ['id', 'professional_id', 'created_at', 'starts_at', 'method', 'duration_min', 'price_minor', 'currency', 'status'],
            fn (CarbonImmutable $from, CarbonImmutable $until) => Appointment::query()->where('created_at', '>=', $from)->where('created_at', '<', $until)
                ->orderBy('created_at')->lazy(500)->map(fn (Appointment $a) => [
                    $a->id, $a->professional_id, $a->created_at->toIso8601String(), $a->starts_at->toIso8601String(),
                    $a->method, $a->duration_min, $a->price_minor, $a->currency, $a->status->value,
                ]),
            Permission::BookingsView);
    }

    public static function getPages(): array
    {
        return ['index' => ListAppointments::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SafetyIncidents;

use App\Filament\Admin\Resources\SafetyIncidents\Pages\ListSafetyIncidents;
use App\Filament\Admin\Resources\SafetyIncidents\Pages\ViewSafetyIncident;
use App\Modules\Safety\Application\SafetyReports;
use App\Modules\Safety\Domain\IncidentStatus;
use App\Modules\Safety\Domain\Severity;
use App\Modules\Safety\Models\SafetyIncident;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Review queue for clinical safety officers (incidents.review). The list shows no content; opening an
 * incident shows the description and is audited. What to do next follows the approved procedure (D-08).
 */
final class SafetyIncidentResource extends Resource
{
    protected static ?string $model = SafetyIncident::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    public static function getModelLabel(): string
    {
        return __('Insiden keselamatan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Insiden keselamatan');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('Dilaporkan')->dateTime(),
            TextEntry::make('reporter_role')->label('Pelapor'),
            TextEntry::make('kind')->label('Jenis')->formatStateUsing(fn ($state) => $state->value),
            TextEntry::make('severity')->label('Tingkat')->badge()->formatStateUsing(fn ($state) => $state->value),
            TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => $state->value),
            TextEntry::make('session_id')->label('Sesi')->placeholder('-'),
            TextEntry::make('description')->label('Uraian')->columnSpanFull(),
            TextEntry::make('actions_taken')->label('Tindakan yang sudah diambil')->columnSpanFull()->placeholder('-'),
            TextEntry::make('reviewed_at')->label('Ditinjau')->dateTime()->placeholder('-'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Dilaporkan')->dateTime()->sortable(),
                TextColumn::make('severity')->label('Tingkat')->badge()->formatStateUsing(fn (Severity $state) => $state->value)
                    ->color(fn (Severity $state) => $state->urgent() ? 'danger' : 'warning'),
                TextColumn::make('kind')->label('Jenis')->formatStateUsing(fn ($state) => $state->value),
                TextColumn::make('reporter_role')->label('Pelapor'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (IncidentStatus $state) => $state->value),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(IncidentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all())
                    ->default(IncidentStatus::Open->value),
                SelectFilter::make('severity')->label('Tingkat')
                    ->options(collect(Severity::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function statusAction(IncidentStatus $to, string $label): Action
    {
        return Action::make('mark_'.$to->value)
            ->label($label)
            ->requiresConfirmation()
            ->visible(fn (SafetyIncident $record) => $record->status !== $to && $record->status !== IncidentStatus::Closed)
            ->authorize(fn (SafetyIncident $record) => auth()->user()?->can('review', $record) ?? false)
            ->action(function (SafetyIncident $record) use ($to): void {
                app(SafetyReports::class)->review($record, (string) auth()->id(), $to);
                Notification::make()->title('Status diperbarui')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSafetyIncidents::route('/'),
            'view' => ViewSafetyIncident::route('/{record}'),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Settlements;

use App\Filament\Admin\Resources\Settlements\Pages\ManageSettlements;
use App\Filament\Admin\Support\Rupiah;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Application\Settlements;
use App\Modules\Payment\Models\Settlement;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Gateway settlements (gross, fees, net into the bank), entered from the gateway's settlement report. */
final class SettlementResource extends Resource
{
    protected static ?string $model = Settlement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    public static function getModelLabel(): string
    {
        return __('Settlement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Settlement gateway');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label('Referensi')->searchable(),
                TextColumn::make('settled_on')->label('Tanggal')->date()->sortable(),
                TextColumn::make('gross_minor')->label('Bruto')->formatStateUsing(fn ($state, Settlement $record) => Rupiah::format($state, $record->currency)),
                TextColumn::make('fee_minor')->label('Biaya gateway')->formatStateUsing(fn ($state, Settlement $record) => Rupiah::format($state, $record->currency)),
            ])
            ->defaultSort('settled_on', 'desc');
    }

    public static function recordAction(): Action
    {
        return Action::make('record')->label('Catat settlement')->icon(Heroicon::OutlinedPlus)
            ->authorize(fn () => auth()->user()?->can(Permission::SettlementsRecord->value) ?? false)
            ->schema([
                TextInput::make('reference')->label('Referensi settlement')->required()->maxLength(100),
                DatePicker::make('settled_on')->label('Tanggal masuk rekening')->required()->native(false),
                TextInput::make('gross_rupiah')->label('Bruto (Rupiah)')->required()->integer()->minValue(1),
                TextInput::make('fee_rupiah')->label('Biaya gateway (Rupiah)')->required()->integer()->minValue(0),
            ])
            ->action(function (array $data): void {
                app(Settlements::class)->record(
                    (string) $data['reference'], 'IDR', (int) $data['gross_rupiah'] * 100, (int) $data['fee_rupiah'] * 100,
                    CarbonImmutable::parse((string) $data['settled_on']), (string) auth()->id(),
                );
                Notification::make()->title('Settlement dicatat')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageSettlements::route('/')];
    }
}

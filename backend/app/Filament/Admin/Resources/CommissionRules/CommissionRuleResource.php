<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\CommissionRules;

use App\Filament\Admin\Resources\CommissionRules\Pages\ManageCommissionRules;
use App\Modules\Payment\Application\CommissionRules;
use App\Modules\Payment\Domain\CommissionRuleStatus;
use App\Modules\Payment\Models\CommissionRule;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Commission configuration with four-eyes control. A rule applies to orders created after it takes effect. */
final class CommissionRuleResource extends Resource
{
    protected static ?string $model = CommissionRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    public static function getModelLabel(): string
    {
        return __('Aturan komisi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Aturan komisi');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('country_code')->label('Negara'),
                TextColumn::make('category_code')->label('Kategori')->placeholder('semua'),
                TextColumn::make('commission_bps')->label('Komisi platform')->formatStateUsing(fn ($state) => ($state / 100).' %'),
                TextColumn::make('effective_from')->label('Berlaku mulai')->dateTime()->sortable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (CommissionRuleStatus $state) => $state->value),
                TextColumn::make('reason')->label('Alasan')->limit(40)->placeholder('-'),
            ])
            ->defaultSort('effective_from', 'desc')
            ->recordActions([self::decideAction(true), self::decideAction(false)]);
    }

    public static function proposeAction(): Action
    {
        return Action::make('propose')->label('Usulkan aturan')->icon(Heroicon::OutlinedPlus)
            ->authorize(fn () => auth()->user()?->can('propose', CommissionRule::class) ?? false)
            ->schema([
                TextInput::make('country_code')->label('Negara (ISO 3166-1)')->required()->length(2)->default('ID'),
                TextInput::make('category_code')->label('Kategori (kosong = semua)')->maxLength(32),
                TextInput::make('commission_bps')->label('Komisi platform (basis poin; 1000 = 10 %)')->required()->integer()->minValue(0)->maxValue(10000),
                DateTimePicker::make('effective_from')->label('Berlaku mulai')->required()->native(false),
                Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(500),
            ])
            ->action(function (array $data): void {
                app(CommissionRules::class)->propose(
                    (string) $data['country_code'],
                    filled($data['category_code'] ?? null) ? (string) $data['category_code'] : null,
                    (int) $data['commission_bps'],
                    CarbonImmutable::parse((string) $data['effective_from']),
                    (string) $data['reason'],
                    (string) auth()->id(),
                );
                Notification::make()->title('Aturan diusulkan; menunggu persetujuan orang lain')->success()->send();
            });
    }

    public static function decideAction(bool $approve): Action
    {
        return Action::make($approve ? 'approve' : 'reject')
            ->label($approve ? 'Setujui' : 'Tolak')->color($approve ? 'success' : 'danger')
            ->requiresConfirmation()
            ->visible(fn (CommissionRule $record) => $record->status === CommissionRuleStatus::Proposed)
            ->authorize(fn (CommissionRule $record) => auth()->user()?->can('decide', $record) ?? false)
            ->action(function (CommissionRule $record) use ($approve): void {
                app(CommissionRules::class)->decide($record, (string) auth()->id(), $approve);
                Notification::make()->title($approve ? 'Aturan disetujui' : 'Aturan ditolak')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageCommissionRules::route('/')];
    }
}

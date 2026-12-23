<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\FeatureFlags;

use App\Filament\Admin\Resources\FeatureFlags\Pages\ManageFeatureFlags;
use App\Modules\Settings\Contracts\FeatureFlags;
use App\Modules\Settings\Domain\ChangeRule;
use App\Modules\Settings\Models\FeatureFlag;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Feature flags. safety.* flags are locked here: they follow the Clinical Lead's sign-off (D-08). */
final class FeatureFlagResource extends Resource
{
    protected static ?string $model = FeatureFlag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    public static function getModelLabel(): string
    {
        return __('Feature flag');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Feature flags');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label('Kunci')->searchable()->sortable(),
                TextColumn::make('country_code')->label('Negara')->placeholder('global'),
                IconColumn::make('enabled')->label('Aktif')->boolean(),
                TextColumn::make('rule')->label('Aturan ubah')->state(fn (FeatureFlag $record) => ChangeRule::for($record->key)->value)->badge(),
                TextColumn::make('description')->label('Keterangan')->wrap()->limit(80)->placeholder('-'),
            ])
            ->defaultSort('key')
            ->recordActions([
                Action::make('toggle')
                    ->label(fn (FeatureFlag $record) => $record->enabled ? 'Matikan' : 'Aktifkan')
                    ->requiresConfirmation()
                    ->visible(fn (FeatureFlag $record) => auth()->user()?->can('change', $record) ?? false)
                    ->action(function (FeatureFlag $record): void {
                        app(FeatureFlags::class)->set($record->key, ! $record->enabled, $record->country_code, (string) auth()->id());
                        Notification::make()->title('Feature flag diubah')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFeatureFlags::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SystemSettings;

use App\Filament\Admin\Resources\SystemSettings\Pages\ManageSystemSettings;
use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Settings\Contracts\Settings;
use App\Modules\Settings\Domain\ChangeRule;
use App\Modules\Settings\Models\SystemSetting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/** System settings. Every change goes through Settings::set (audited with old and new value) and ChangeRule. */
final class SystemSettingResource extends Resource
{
    protected static ?string $model = SystemSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    public static function getModelLabel(): string
    {
        return __('Pengaturan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pengaturan sistem');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label('Kunci')->searchable()->sortable(),
                TextColumn::make('country_code')->label('Negara')->placeholder('global'),
                TextColumn::make('value')->label('Nilai')->formatStateUsing(fn ($state) => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                TextColumn::make('rule')->label('Aturan ubah')->state(fn (SystemSetting $record) => ChangeRule::for($record->key)->value)->badge(),
                TextColumn::make('description')->label('Keterangan')->wrap()->limit(80)->placeholder('-'),
            ])
            ->defaultSort('key')
            ->recordActions([
                Action::make('change')->label('Ubah')
                    ->visible(fn (SystemSetting $record) => auth()->user()?->can('change', $record) ?? false)
                    ->fillForm(fn (SystemSetting $record) => ['value' => json_encode($record->value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)])
                    ->schema([
                        TextInput::make('value')->label('Nilai baru (JSON, mis. 24 atau "teks" atau true)')->required(),
                        Textarea::make('reason')->label('Alasan perubahan')->required()->minLength(10)->maxLength(500),
                    ])
                    ->action(function (SystemSetting $record, array $data): void {
                        $value = json_decode((string) $data['value'], true);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            throw ValidationException::withMessages(['mountedActions.0.data.value' => 'Bukan JSON yang valid.']);
                        }
                        if (gettype($value) !== gettype($record->value) && ! (is_numeric($value) && is_numeric($record->value))) {
                            throw ValidationException::withMessages(['mountedActions.0.data.value' => 'Tipe nilai harus sama dengan nilai lama.']);
                        }
                        app(Settings::class)->set($record->key, $value, $record->country_code, (string) auth()->id());
                        app(AuditLogger::class)->record('settings.change_reason', (string) auth()->id(), 'system_setting', $record->key, ['reason' => (string) $data['reason']]);
                        Notification::make()->title('Pengaturan diubah')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSystemSettings::route('/')];
    }
}

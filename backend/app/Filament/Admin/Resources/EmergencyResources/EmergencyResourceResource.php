<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\EmergencyResources;

use App\Filament\Admin\Resources\EmergencyResources\Pages\ManageEmergencyResources;
use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Safety\Models\EmergencyResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * SAF-02: per-country emergency contacts. An entry is shown to users only after someone verified it
 * (e.g. called the number) and only until its review date, 6 months later. Editing the name, number,
 * hours or country voids the verification.
 */
final class EmergencyResourceResource extends Resource
{
    protected static ?string $model = EmergencyResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    public static function getModelLabel(): string
    {
        return __('Kontak darurat');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kontak darurat');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('country_code')->label('Negara (ISO 3166-1)')->required()->length(2)
                ->dehydrateStateUsing(fn (string $state) => strtoupper($state)),
            TextInput::make('name')->label('Nama layanan')->required()->maxLength(150),
            TextInput::make('phone')->label('Nomor')->required()->maxLength(40),
            TextInput::make('hours')->label('Jam layanan')->maxLength(100),
            TagsInput::make('languages')->label('Bahasa (kode)')->required(),
            Textarea::make('description')->label('Keterangan')->maxLength(500)->columnSpanFull(),
            TextInput::make('sort')->label('Urutan')->numeric()->default(0),
            Toggle::make('active')->label('Aktif'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('country_code')->label('Negara')->sortable(),
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('phone')->label('Nomor'),
                IconColumn::make('active')->label('Aktif')->boolean(),
                TextColumn::make('verified_at')->label('Diverifikasi')->dateTime()->placeholder('belum'),
                TextColumn::make('review_due_on')->label('Tinjau ulang')->date()->placeholder('-')
                    ->color(fn (EmergencyResource $r) => $r->review_due_on?->isPast() ? 'danger' : null),
            ])
            ->defaultSort('country_code')
            ->recordActions([EditAction::make(), self::verifyAction()]);
    }

    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->label('Tandai terverifikasi')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->requiresConfirmation()
            ->modalDescription('Konfirmasi bahwa Anda sudah memeriksa langsung nama, nomor, dan jam layanan ini hari ini. Kontak akan tampil ke pengguna selama 6 bulan.')
            ->authorize(fn (EmergencyResource $record) => auth()->user()?->can('update', $record) ?? false)
            ->action(function (EmergencyResource $record): void {
                $record->forceFill([
                    'verified_at' => now(),
                    'verified_by' => (string) auth()->id(),
                    'review_due_on' => now()->addMonths(EmergencyResource::REVIEW_MONTHS)->toDateString(),
                ])->save();
                app(AuditLogger::class)->record('emergency_resource.verified', (string) auth()->id(), 'emergency_resource', $record->id);
                Notification::make()->title('Kontak terverifikasi')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageEmergencyResources::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Professionals;

use App\Filament\Admin\Resources\Professionals\Pages\ListProfessionals;
use App\Filament\Admin\Resources\Professionals\Pages\ViewProfessional;
use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Professional\Application\ProfessionalVerifier;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Infrastructure\CredentialFileStore;
use App\Modules\Professional\Models\ProfessionalCredential;
use App\Modules\Professional\Models\ProfessionalProfile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Verification queue for verification officers (professionals.verify).
 * Credential numbers and documents are shown in full only here, and every document download is audited.
 */
final class ProfessionalResource extends Resource
{
    protected static ?string $model = ProfessionalProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $recordTitleAttribute = 'public_name';

    public static function getModelLabel(): string
    {
        return __('Profesional');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Verifikasi profesional');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category', 'specializations', 'credentials', 'offerings', 'verifications']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('public_name')->label('Nama praktik'),
            TextEntry::make('verification_status')->label('Status')->badge()->formatStateUsing(fn (VerificationStatus $state) => $state->value),
            TextEntry::make('category.name_id')->label('Kategori'),
            TextEntry::make('country_code')->label('Negara'),
            TextEntry::make('years_experience')->label('Pengalaman (tahun)'),
            TextEntry::make('languages')->label('Bahasa')->badge(),
            TextEntry::make('specializations.name_id')->label('Spesialisasi')->badge(),
            TextEntry::make('submitted_at')->label('Diajukan')->dateTime()->placeholder('-'),
            TextEntry::make('bio')->columnSpanFull()->placeholder('-'),
            RepeatableEntry::make('credentials')->label('Kredensial')->columnSpanFull()->schema([
                TextEntry::make('type')->label('Jenis')->formatStateUsing(fn ($state) => $state->value),
                TextEntry::make('number')->label('Nomor'),
                TextEntry::make('issuer')->label('Penerbit'),
                TextEntry::make('expires_on')->label('Berlaku sampai')->date()->placeholder('-'),
                TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => $state->value),
            ])->columns(5),
            RepeatableEntry::make('offerings')->label('Layanan')->columnSpanFull()->schema([
                TextEntry::make('method')->formatStateUsing(fn ($state) => $state->value),
                TextEntry::make('duration_min')->suffix(' menit'),
                TextEntry::make('price_minor')->label('Harga (minor unit)')->numeric(),
                TextEntry::make('active')->formatStateUsing(fn (bool $state) => $state ? 'aktif' : 'nonaktif'),
            ])->columns(4),
            RepeatableEntry::make('verifications')->label('Riwayat keputusan')->columnSpanFull()->schema([
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('status')->formatStateUsing(fn ($state) => $state->value),
                TextEntry::make('reason')->placeholder('-'),
            ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('public_name')->label('Nama praktik')->searchable(),
                TextColumn::make('category_code')->label('Kategori'),
                TextColumn::make('verification_status')->label('Status')->badge()->formatStateUsing(fn (VerificationStatus $state) => $state->value),
                TextColumn::make('submitted_at')->label('Diajukan')->dateTime()->sortable(),
            ])
            ->defaultSort('submitted_at')
            ->filters([
                SelectFilter::make('verification_status')->label('Status')
                    ->options(collect(VerificationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all())
                    ->default(VerificationStatus::Submitted->value),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Verifikasi')
            ->color('success')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->visible(fn (ProfessionalProfile $record) => $record->verification_status === VerificationStatus::Submitted)
            ->authorize(fn (ProfessionalProfile $record) => auth()->user()?->can('review', $record) ?? false)
            ->modalDescription('Centang hanya kredensial yang sudah Anda cocokkan dengan registri penerbit. Kredensial lain yang masih menunggu akan ditandai ditolak.')
            ->schema([
                CheckboxList::make('valid_credentials')->label('Kredensial terverifikasi')->required()
                    ->options(fn (ProfessionalProfile $record) => $record->credentials
                        ->mapWithKeys(fn (ProfessionalCredential $c) => [$c->id => $c->type->value.' — '.$c->issuer.' ('.($c->expires_on?->toDateString() ?? 'tanpa masa berlaku').')'])->all()),
                Textarea::make('note')->label('Catatan')->maxLength(500),
            ])
            ->action(function (ProfessionalProfile $record, array $data): void {
                app(ProfessionalVerifier::class)->approve($record, (string) auth()->id(), array_values((array) $data['valid_credentials']), $data['note'] ?? null);
                Notification::make()->title('Profesional terverifikasi')->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Tolak')
            ->color('danger')
            ->icon(Heroicon::OutlinedXCircle)
            ->visible(fn (ProfessionalProfile $record) => $record->verification_status === VerificationStatus::Submitted)
            ->authorize(fn (ProfessionalProfile $record) => auth()->user()?->can('review', $record) ?? false)
            ->schema([Textarea::make('reason')->label('Alasan (dikirim ke pendaftar)')->required()->minLength(10)->maxLength(1000)])
            ->action(function (ProfessionalProfile $record, array $data): void {
                app(ProfessionalVerifier::class)->reject($record, (string) auth()->id(), (string) $data['reason']);
                Notification::make()->title('Pendaftaran ditolak')->success()->send();
            });
    }

    public static function suspendAction(): Action
    {
        return Action::make('suspend')
            ->label('Suspend')
            ->color('danger')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->requiresConfirmation()
            ->visible(fn (ProfessionalProfile $record) => $record->verification_status === VerificationStatus::Verified)
            ->authorize(fn (ProfessionalProfile $record) => auth()->user()?->can('review', $record) ?? false)
            ->modalDescription('Profesional langsung berhenti menerima pemesanan baru.')
            ->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(1000)])
            ->action(function (ProfessionalProfile $record, array $data): void {
                app(ProfessionalVerifier::class)->suspend($record, (string) auth()->id(), (string) $data['reason']);
                Notification::make()->title('Profesional disuspend')->success()->send();
            });
    }

    public static function downloadCredentialAction(): Action
    {
        return Action::make('downloadCredential')
            ->label('Unduh dokumen')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->authorize(fn (ProfessionalProfile $record) => auth()->user()?->can('review', $record) ?? false)
            ->schema([
                Select::make('credential')->label('Dokumen')->required()
                    ->options(fn (ProfessionalProfile $record) => $record->credentials->whereNotNull('file_path')
                        ->mapWithKeys(fn (ProfessionalCredential $c) => [$c->id => $c->type->value.' — '.$c->issuer])->all()),
            ])
            ->action(function (ProfessionalProfile $record, array $data): StreamedResponse {
                /** @var ProfessionalCredential $credential */
                $credential = $record->credentials()->whereKey($data['credential'])->firstOrFail();
                app(AuditLogger::class)->record('professional.credential_downloaded', (string) auth()->id(), 'professional', $record->id, [
                    'credential_id' => $credential->id,
                ]);
                $bytes = app(CredentialFileStore::class)->get((string) $credential->file_path);
                $ext = match ($credential->file_mime) {
                    'application/pdf' => 'pdf', 'image/png' => 'png', default => 'jpg'
                };

                return response()->streamDownload(fn () => print ($bytes), 'credential-'.$credential->id.'.'.$ext, [
                    'Content-Type' => (string) $credential->file_mime,
                ]);
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProfessionals::route('/'),
            'view' => ViewProfessional::route('/{record}'),
        ];
    }
}

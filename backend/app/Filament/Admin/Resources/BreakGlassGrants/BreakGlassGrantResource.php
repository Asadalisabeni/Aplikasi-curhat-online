<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\BreakGlassGrants;

use App\Filament\Admin\Resources\BreakGlassGrants\Pages\ListBreakGlassGrants;
use App\Filament\Admin\Resources\BreakGlassGrants\Pages\OpenBreakGlassSession;
use App\Filament\Admin\Resources\BreakGlassGrants\Pages\ViewBreakGlassGrant;
use App\Filament\Admin\Support\CsvExport;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Safety\Application\BreakGlassAccess;
use App\Modules\Safety\Domain\BreakGlassCategory;
use App\Modules\Safety\Domain\BreakGlassStatus;
use App\Modules\Safety\Models\BreakGlassGrant;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Break-glass (DL-006). Clinical safety officers request; a different person with break_glass.approve decides.
 * Only the requester can open the session content, read-only, while the grant is active.
 */
final class BreakGlassGrantResource extends Resource
{
    protected static ?string $model = BreakGlassGrant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    public static function getModelLabel(): string
    {
        return __('Akses break-glass');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Break-glass');
    }

    /** Requesters see only their own requests; approvers see all. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user !== null && $user->can(Permission::BreakGlassApprove->value) ? $query : $query->where('requested_by', (string) auth()->id());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('session_id')->label('Sesi konsultasi'),
            TextEntry::make('category')->label('Kategori')->formatStateUsing(fn (BreakGlassCategory $state) => $state->value),
            TextEntry::make('status')->badge()->formatStateUsing(fn (BreakGlassStatus $state, BreakGlassGrant $record) => $record->isActive() ? 'active' : $state->value),
            TextEntry::make('reason')->label('Alasan')->columnSpanFull(),
            TextEntry::make('incident_id')->label('Insiden terkait')->placeholder('-'),
            TextEntry::make('created_at')->label('Diajukan')->dateTime(),
            TextEntry::make('decided_at')->label('Diputuskan')->dateTime()->placeholder('-'),
            TextEntry::make('decision_note')->label('Catatan keputusan')->placeholder('-'),
            TextEntry::make('expires_at')->label('Berakhir')->dateTime()->placeholder('-'),
            TextEntry::make('access_count')->label('Jumlah akses'),
            TextEntry::make('last_accessed_at')->label('Akses terakhir')->dateTime()->placeholder('-'),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('session_id')->label('Sesi')->formatStateUsing(fn (string $state) => substr($state, 0, 8)),
                TextColumn::make('category')->label('Kategori')->formatStateUsing(fn (BreakGlassCategory $state) => $state->value),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (BreakGlassStatus $state, BreakGlassGrant $record) => $record->isActive() ? 'active' : ($state === BreakGlassStatus::Approved ? 'expired' : $state->value))
                    ->color(fn (BreakGlassStatus $state) => $state === BreakGlassStatus::Requested ? 'warning' : null),
                TextColumn::make('created_at')->label('Diajukan')->dateTime()->sortable(),
                TextColumn::make('expires_at')->label('Berakhir')->dateTime()->placeholder('-'),
                TextColumn::make('access_count')->label('Akses'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([ViewAction::make()]);
    }

    public static function requestAction(): Action
    {
        return Action::make('request')->label('Ajukan akses')->icon(Heroicon::OutlinedKey)->color('danger')
            ->authorize(fn () => auth()->user()?->can('create', BreakGlassGrant::class) ?? false)
            ->modalDescription('Akses hanya untuk satu sesi, read-only, dan baru berlaku setelah disetujui orang lain. Setiap pembukaan dicatat.')
            ->schema([
                TextInput::make('session_id')->label('ID sesi konsultasi')->required()->uuid(),
                Select::make('category')->label('Kategori')->required()->options([
                    BreakGlassCategory::SafetyRisk->value => 'Risiko keselamatan',
                    BreakGlassCategory::AbuseInvestigation->value => 'Investigasi penyalahgunaan',
                    BreakGlassCategory::LegalRequest->value => 'Permintaan hukum (sudah diverifikasi legal)',
                    BreakGlassCategory::DataSubjectRequest->value => 'Permintaan pemilik data',
                ]),
                TextInput::make('incident_id')->label('ID insiden (opsional)')->uuid(),
                Textarea::make('reason')->label('Alasan')->required()->minLength(20)->maxLength(1000),
            ])
            ->action(function (array $data): void {
                app(BreakGlassAccess::class)->request((string) auth()->id(), (string) $data['session_id'],
                    BreakGlassCategory::from((string) $data['category']), (string) $data['reason'],
                    filled($data['incident_id'] ?? null) ? (string) $data['incident_id'] : null);
                Notification::make()->title('Permintaan dikirim; menunggu persetujuan orang lain')->success()->send();
            });
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('Setujui')->color('danger')->icon(Heroicon::OutlinedLockOpen)
            ->visible(fn (BreakGlassGrant $record) => auth()->user()?->can('decide', $record) ?? false)
            ->modalDescription('Pengaju akan dapat membaca pesan dan catatan klinis sesi ini selama waktu terbatas. Anda sendiri tidak mendapat akses ke isi.')
            ->schema([Textarea::make('note')->label('Catatan (opsional)')->maxLength(500)])
            ->action(function (BreakGlassGrant $record, array $data): void {
                app(BreakGlassAccess::class)->approve($record, (string) auth()->id(), filled($data['note'] ?? null) ? (string) $data['note'] : null);
                Notification::make()->title('Akses disetujui')->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->label('Tolak')->color('gray')->icon(Heroicon::OutlinedXCircle)
            ->visible(fn (BreakGlassGrant $record) => auth()->user()?->can('decide', $record) ?? false)
            ->schema([Textarea::make('note')->label('Alasan penolakan')->required()->minLength(5)->maxLength(500)])
            ->action(function (BreakGlassGrant $record, array $data): void {
                app(BreakGlassAccess::class)->reject($record, (string) auth()->id(), (string) $data['note']);
                Notification::make()->title('Permintaan ditolak')->success()->send();
            });
    }

    public static function revokeAction(): Action
    {
        return Action::make('revoke')->label('Akhiri akses')->color('gray')->requiresConfirmation()
            ->visible(fn (BreakGlassGrant $record) => auth()->user()?->can('revoke', $record) ?? false)
            ->action(function (BreakGlassGrant $record): void {
                app(BreakGlassAccess::class)->revoke($record, (string) auth()->id());
                Notification::make()->title('Akses diakhiri')->success()->send();
            });
    }

    public static function openAction(): Action
    {
        return Action::make('open')->label('Buka sesi (read-only)')->color('danger')->icon(Heroicon::OutlinedEye)
            ->visible(fn (BreakGlassGrant $record) => auth()->user()?->can('open', $record) ?? false)
            ->url(fn (BreakGlassGrant $record) => self::getUrl('open', ['record' => $record]));
    }

    /** Weekly break-glass report (security-architecture §4): metadata only, never the reason or content. */
    public static function exportAction(): Action
    {
        return CsvExport::action('break-glass',
            ['id', 'session_id', 'category', 'status', 'requested_by', 'created_at', 'decided_by', 'decided_at', 'expires_at', 'revoked_at', 'access_count', 'last_accessed_at'],
            fn (CarbonImmutable $from, CarbonImmutable $until) => BreakGlassGrant::query()->when(! (auth()->user()?->can(Permission::BreakGlassApprove->value) ?? false), fn ($q) => $q->where('requested_by', (string) auth()->id()))->where('created_at', '>=', $from)->where('created_at', '<', $until)
                ->orderBy('created_at')->get()->map(fn (BreakGlassGrant $g) => [
                    $g->id, $g->session_id, $g->category->value, $g->status->value, $g->requested_by, $g->created_at->toIso8601String(),
                    $g->decided_by, $g->decided_at?->toIso8601String(), $g->expires_at?->toIso8601String(), $g->revoked_at?->toIso8601String(),
                    $g->access_count, $g->last_accessed_at?->toIso8601String(),
                ]),
            Permission::BreakGlassApprove);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBreakGlassGrants::route('/'),
            'view' => ViewBreakGlassGrant::route('/{record}'),
            'open' => OpenBreakGlassSession::route('/{record}/session'),
        ];
    }
}

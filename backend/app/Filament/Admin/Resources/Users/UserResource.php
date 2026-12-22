<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users;

use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Modules\Identity\Application\ChangeUserStatus;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read + suspend/reactivate only. Shows no date of birth, consultation or clinical data
 * (docs/03-security/security-architecture.md §3).
 */
final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'email';

    public static function getModelLabel(): string
    {
        return __('Pengguna');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pengguna');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['profile', 'roles']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('email'),
            TextEntry::make('profile.display_name')->label('Nama tampilan')->placeholder('-'),
            TextEntry::make('status')->badge()->formatStateUsing(fn (UserStatus $state) => $state->value),
            TextEntry::make('roles.name')->label('Role')->badge(),
            TextEntry::make('country_code')->label('Negara'),
            TextEntry::make('locale'),
            TextEntry::make('timezone'),
            TextEntry::make('email_verified_at')->label('Email terverifikasi')->dateTime()->placeholder('Belum'),
            TextEntry::make('phone_verified_at')->label('Telepon terverifikasi')->dateTime()->placeholder('Belum'),
            TextEntry::make('last_login_at')->label('Login terakhir')->dateTime()->placeholder('-'),
            TextEntry::make('created_at')->label('Terdaftar')->dateTime(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('profile.display_name')->label('Nama tampilan'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (UserStatus $state) => $state->value),
                TextColumn::make('roles.name')->label('Role')->badge(),
                TextColumn::make('country_code')->label('Negara'),
                TextColumn::make('created_at')->label('Terdaftar')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(UserStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all()),
                SelectFilter::make('roles')->relationship('roles', 'name')->label('Role'),
            ])
            ->recordActions([
                ViewAction::make(),
                self::suspendAction(),
                self::reactivateAction(),
            ]);
    }

    public static function suspendAction(): Action
    {
        return Action::make('suspend')
            ->label('Suspend')
            ->color('danger')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->requiresConfirmation()
            ->modalDescription('Semua sesi pengguna akan langsung dicabut. Tindakan ini dicatat di audit log.')
            ->schema([
                Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(500),
            ])
            ->authorize(fn (User $record) => auth()->user()?->can('suspend', $record) ?? false)
            ->action(function (User $record, array $data): void {
                /** @var User $actor */
                $actor = auth()->user();
                app(ChangeUserStatus::class)->suspend($record, $actor, (string) $data['reason']);
                Notification::make()->title('Akun disuspend')->success()->send();
            });
    }

    public static function reactivateAction(): Action
    {
        return Action::make('reactivate')
            ->label('Aktifkan kembali')
            ->color('success')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->requiresConfirmation()
            ->schema([
                Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(500),
            ])
            ->authorize(fn (User $record) => auth()->user()?->can('reactivate', $record) ?? false)
            ->action(function (User $record, array $data): void {
                /** @var User $actor */
                $actor = auth()->user();
                app(ChangeUserStatus::class)->reactivate($record, $actor, (string) $data['reason']);
                Notification::make()->title('Akun diaktifkan kembali')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'view' => ViewUser::route('/{record}'),
        ];
    }
}

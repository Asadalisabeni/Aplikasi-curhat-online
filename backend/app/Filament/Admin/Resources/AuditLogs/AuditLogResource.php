<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AuditLogs;

use App\Filament\Admin\Resources\AuditLogs\Pages\ManageAuditLogs;
use App\Modules\Audit\Models\AuditLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Read-only audit trail (permission audit.view). There is deliberately no create, edit or delete.
 */
final class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $recordTitleAttribute = 'action';

    public static function getModelLabel(): string
    {
        return __('Audit log');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('Waktu')->dateTime(),
            TextEntry::make('action')->label('Aksi'),
            TextEntry::make('actor_id')->label('Aktor')->placeholder('sistem'),
            TextEntry::make('subject_type')->label('Subjek')->placeholder('-'),
            TextEntry::make('subject_id')->label('ID subjek')->placeholder('-'),
            TextEntry::make('ip')->placeholder('-'),
            TextEntry::make('request_id')->placeholder('-'),
            TextEntry::make('context')->label('Konteks')
                ->formatStateUsing(fn ($state) => json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                ->columnSpanFull(),
            TextEntry::make('prev_hash')->label('Hash sebelumnya')->columnSpanFull(),
            TextEntry::make('hash')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime()->sortable(),
                TextColumn::make('action')->label('Aksi')->searchable(),
                TextColumn::make('actor_id')->label('Aktor')->searchable()->placeholder('sistem'),
                TextColumn::make('subject_type')->label('Subjek'),
                TextColumn::make('subject_id')->label('ID subjek')->searchable(),
                TextColumn::make('request_id')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('action')->options(fn () => AuditLog::query()->distinct()->orderBy('action')->pluck('action', 'action')->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAuditLogs::route('/')];
    }
}

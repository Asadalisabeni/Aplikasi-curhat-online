<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\LedgerAccounts;

use App\Filament\Admin\Resources\LedgerAccounts\Pages\ManageLedgerAccounts;
use App\Filament\Admin\Support\Rupiah;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Domain\AccountCode;
use App\Modules\Ledger\Models\LedgerAccount;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Read-only balances from the double-entry ledger (the source of every financial report). */
final class LedgerAccountResource extends Resource
{
    protected static ?string $model = LedgerAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    public static function getModelLabel(): string
    {
        return __('Akun ledger');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ledger');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->sortable()
                    ->formatStateUsing(fn (string $state) => $state.' '.(AccountCode::tryFrom($state)->name ?? '')),
                TextColumn::make('owner_id')->label('Pemilik (profesional)')->placeholder('platform'),
                TextColumn::make('currency')->label('Mata uang'),
                TextColumn::make('balance')->label('Saldo')
                    ->state(fn (LedgerAccount $record) => app(Ledger::class)->balance(AccountCode::from($record->code), $record->currency, $record->owner_id))
                    ->formatStateUsing(fn ($state, LedgerAccount $record) => Rupiah::format($state, $record->currency)),
            ])
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLedgerAccounts::route('/')];
    }
}

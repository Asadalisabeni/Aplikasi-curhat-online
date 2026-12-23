<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Withdrawals;

use App\Filament\Admin\Resources\Withdrawals\Pages\ListWithdrawals;
use App\Filament\Admin\Resources\Withdrawals\Pages\ViewWithdrawal;
use App\Filament\Admin\Support\Rupiah;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Application\Withdrawals;
use App\Modules\Payment\Domain\WithdrawalStatus;
use App\Modules\Payment\Models\WithdrawalRequest;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Withdrawal queue (withdrawals.approve). Payouts are manual bank transfers (DL-005). Four-eyes: one person
 * approves, a different person confirms the transfer. The full account number is shown only on the detail
 * page, and opening it is audited.
 */
final class WithdrawalResource extends Resource
{
    protected static ?string $model = WithdrawalRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getModelLabel(): string
    {
        return __('Pencairan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pencairan');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('reference')->label('Referensi'),
            TextEntry::make('status')->badge()->formatStateUsing(fn (WithdrawalStatus $state) => $state->value),
            TextEntry::make('amount_minor')->label('Jumlah')->formatStateUsing(fn ($state, WithdrawalRequest $record) => Rupiah::format($state, $record->currency)),
            TextEntry::make('bank_code')->label('Bank'),
            TextEntry::make('account_number')->label('Nomor rekening')->copyable(),
            TextEntry::make('account_holder_name')->label('Nama pemilik rekening'),
            TextEntry::make('created_at')->label('Diajukan')->dateTime(),
            TextEntry::make('approved_at')->label('Disetujui')->dateTime()->placeholder('-'),
            TextEntry::make('completed_at')->label('Ditransfer')->dateTime()->placeholder('-'),
            TextEntry::make('bank_reference')->label('Referensi bank')->placeholder('-'),
            TextEntry::make('rejection_reason')->label('Alasan penolakan')->placeholder('-'),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label('Referensi')->searchable(),
                TextColumn::make('amount_minor')->label('Jumlah')->formatStateUsing(fn ($state, WithdrawalRequest $record) => Rupiah::format($state, $record->currency)),
                TextColumn::make('bank_code')->label('Bank'),
                TextColumn::make('account_last4')->label('Rekening')->formatStateUsing(fn ($state) => '•••• '.$state),
                TextColumn::make('status')->badge()->formatStateUsing(fn (WithdrawalStatus $state) => $state->value),
                TextColumn::make('created_at')->label('Diajukan')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at')
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(WithdrawalStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all())
                    ->default(WithdrawalStatus::Requested->value),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('Setujui')->color('success')->icon(Heroicon::OutlinedCheck)
            ->requiresConfirmation()
            ->visible(fn (WithdrawalRequest $record) => $record->status === WithdrawalStatus::Requested)
            ->authorize(fn () => auth()->user()?->can(Permission::WithdrawalsApprove->value) ?? false)
            ->action(function (WithdrawalRequest $record): void {
                app(Withdrawals::class)->approve($record, (string) auth()->id());
                Notification::make()->title('Pencairan disetujui')->success()->send();
            });
    }

    public static function completeAction(): Action
    {
        return Action::make('complete')->label('Tandai sudah ditransfer')->color('success')->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (WithdrawalRequest $record) => $record->status === WithdrawalStatus::Approved)
            ->authorize(fn (WithdrawalRequest $record) => (auth()->user()?->can(Permission::WithdrawalsApprove->value) ?? false) && $record->approved_by !== auth()->id())
            ->modalDescription('Isi setelah transfer bank benar-benar dilakukan. Harus orang yang berbeda dari yang menyetujui.')
            ->schema([TextInput::make('bank_reference')->label('Nomor referensi bank')->required()->maxLength(100)])
            ->action(function (WithdrawalRequest $record, array $data): void {
                app(Withdrawals::class)->complete($record, (string) auth()->id(), (string) $data['bank_reference']);
                Notification::make()->title('Pencairan selesai')->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->label('Tolak')->color('danger')->icon(Heroicon::OutlinedXCircle)
            ->visible(fn (WithdrawalRequest $record) => in_array($record->status, [WithdrawalStatus::Requested, WithdrawalStatus::Approved], true))
            ->authorize(fn () => auth()->user()?->can(Permission::WithdrawalsApprove->value) ?? false)
            ->modalDescription('Dana kembali ke saldo tersedia profesional.')
            ->schema([Textarea::make('reason')->label('Alasan (dibaca profesional)')->required()->minLength(10)->maxLength(500)])
            ->action(function (WithdrawalRequest $record, array $data): void {
                app(Withdrawals::class)->reject($record, (string) auth()->id(), (string) $data['reason']);
                Notification::make()->title('Pencairan ditolak')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListWithdrawals::route('/'), 'view' => ViewWithdrawal::route('/{record}')];
    }
}

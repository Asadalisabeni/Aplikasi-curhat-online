<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Refunds;

use App\Filament\Admin\Resources\Refunds\Pages\ManageRefunds;
use App\Filament\Admin\Support\Rupiah;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Application\Refunds;
use App\Modules\Payment\Domain\RefundStatus;
use App\Modules\Payment\Models\Refund;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

final class RefundResource extends Resource
{
    protected static ?string $model = Refund::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    public static function getModelLabel(): string
    {
        return __('Pengembalian dana');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pengembalian dana');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label('Referensi')->searchable(),
                TextColumn::make('order.reference')->label('Pembayaran'),
                TextColumn::make('case')->label('Kasus')->formatStateUsing(fn ($state) => $state->value),
                TextColumn::make('amount_minor')->label('Jumlah')->formatStateUsing(fn ($state, Refund $record) => Rupiah::format($state, $record->currency)),
                TextColumn::make('status')->badge()->formatStateUsing(fn (RefundStatus $state) => $state->value)
                    ->color(fn (RefundStatus $state) => $state === RefundStatus::ManualRequired ? 'danger' : null),
                TextColumn::make('failure_code')->label('Kode gagal')->placeholder('-'),
                TextColumn::make('created_at')->label('Dibuat')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(RefundStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all()),
            ])
            ->recordActions([self::completeManuallyAction()]);
    }

    public static function completeManuallyAction(): Action
    {
        return Action::make('completeManually')
            ->label('Tandai sudah ditransfer')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->visible(fn (Refund $record) => $record->status === RefundStatus::ManualRequired)
            ->authorize(fn () => auth()->user()?->can(Permission::RefundsManage->value) ?? false)
            ->modalDescription('Isi setelah dana benar-benar ditransfer ke klien dari rekening operasional.')
            ->schema([TextInput::make('bank_reference')->label('Nomor referensi bank')->required()->maxLength(100)])
            ->action(function (Refund $record, array $data): void {
                app(Refunds::class)->completeManually($record, (string) $data['bank_reference'], (string) auth()->id());
                Notification::make()->title('Pengembalian dana selesai')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ManageRefunds::route('/')];
    }
}

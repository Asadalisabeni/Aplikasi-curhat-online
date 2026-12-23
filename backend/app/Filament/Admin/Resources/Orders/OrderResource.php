<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Orders;

use App\Filament\Admin\Resources\Orders\Pages\ListOrders;
use App\Filament\Admin\Resources\Orders\Pages\ViewOrder;
use App\Filament\Admin\Support\Rupiah;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Payment\Application\Earnings;
use App\Modules\Payment\Application\Refunds;
use App\Modules\Payment\Domain\OrderStatus;
use App\Modules\Payment\Domain\RefundCase;
use App\Modules\Payment\Models\Order;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Payments for finance (finance.view). Shows amounts and statuses only: no session or clinical information. */
final class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getModelLabel(): string
    {
        return __('Pembayaran');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pembayaran');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('reference')->label('Referensi'),
            TextEntry::make('status')->badge()->formatStateUsing(fn (OrderStatus $state) => $state->value),
            TextEntry::make('gross_minor')->label('Dibayar klien')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
            TextEntry::make('commission_bps')->label('Komisi')->formatStateUsing(fn ($state) => ($state / 100).' %'),
            TextEntry::make('platform_fee_minor')->label('Bagian platform')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
            TextEntry::make('professional_amount_minor')->label('Bagian profesional')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
            TextEntry::make('refunded_minor')->label('Dikembalikan')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
            TextEntry::make('paid_at')->label('Dibayar')->dateTime()->placeholder('-'),
            TextEntry::make('service_completed_at')->label('Layanan selesai')->dateTime()->placeholder('-'),
            TextEntry::make('completion_reason')->label('Alasan selesai')->placeholder('-'),
            TextEntry::make('review_required')->label('Ditahan untuk ditinjau')->formatStateUsing(fn (bool $state) => $state ? 'ya' : 'tidak'),
            TextEntry::make('earnings_released_at')->label('Pendapatan dirilis')->dateTime()->placeholder('-'),
            RepeatableEntry::make('refunds')->label('Pengembalian dana')->columnSpanFull()->schema([
                TextEntry::make('reference'),
                TextEntry::make('case')->formatStateUsing(fn ($state) => $state->value),
                TextEntry::make('amount_minor')->formatStateUsing(fn ($state) => Rupiah::format($state)),
                TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => $state->value),
            ])->columns(4),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label('Referensi')->searchable(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (OrderStatus $state) => $state->value),
                TextColumn::make('gross_minor')->label('Jumlah')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
                TextColumn::make('platform_fee_minor')->label('Platform')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
                TextColumn::make('professional_amount_minor')->label('Profesional')->formatStateUsing(fn ($state, Order $record) => Rupiah::format($state, $record->currency)),
                IconColumn::make('review_required')->label('Tinjau')->boolean(),
                TextColumn::make('paid_at')->label('Dibayar')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(collect(OrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all()),
            ])
            ->recordActions([ViewAction::make()]);
    }

    /** Manual refund for cases the automatic policy does not cover (technical failure, professional no-show, dispute). */
    public static function refundAction(): Action
    {
        return Action::make('refund')
            ->label('Kembalikan dana')
            ->color('danger')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (Order $record) => in_array($record->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true))
            ->authorize(fn () => auth()->user()?->can(Permission::RefundsManage->value) ?? false)
            ->schema([
                TextInput::make('amount_rupiah')->label('Jumlah (Rupiah, tanpa titik)')->required()->integer()->minValue(1),
                Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(500),
            ])
            ->modalDescription('Dana dikembalikan ke klien lewat gateway bila metode pembayarannya mendukung; bila tidak, pengembalian masuk antrean transfer manual.')
            ->action(function (Order $record, array $data): void {
                app(Refunds::class)->create($record, (int) $data['amount_rupiah'] * 100, RefundCase::Manual, (string) $data['reason'], (string) auth()->id());
                Notification::make()->title('Pengembalian dana dibuat')->success()->send();
            });
    }

    public static function releaseAction(): Action
    {
        return Action::make('release')
            ->label('Rilis pendapatan profesional')
            ->icon(Heroicon::OutlinedLockOpen)
            ->requiresConfirmation()
            ->modalDescription('Hanya setelah peninjauan selesai (mis. sesi diakhiri karena alasan keselamatan).')
            ->visible(fn (Order $record) => $record->review_required && $record->earnings_released_at === null)
            ->authorize(fn () => auth()->user()?->can(Permission::RefundsManage->value) ?? false)
            ->action(function (Order $record): void {
                app(Earnings::class)->releaseReviewed($record, (string) auth()->id());
                Notification::make()->title('Pendapatan dirilis')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/'), 'view' => ViewOrder::route('/{record}')];
    }
}

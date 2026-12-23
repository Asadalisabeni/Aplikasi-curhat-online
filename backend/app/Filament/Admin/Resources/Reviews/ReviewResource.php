<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Reviews;

use App\Filament\Admin\Resources\Reviews\Pages\ListReviews;
use App\Modules\Review\Application\Reviews;
use App\Modules\Review\Domain\ReportStatus;
use App\Modules\Review\Domain\ReviewStatus;
use App\Modules\Review\Models\Review;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Review moderation (moderation.manage). Reviews are hidden or restored with a reason, never edited or deleted. */
final class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    public static function getModelLabel(): string
    {
        return __('Ulasan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ulasan');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount(['reports as open_reports_count' => fn ($q) => $q->where('status', ReportStatus::Open->value)]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('rating')->label('Rating')->formatStateUsing(fn (int $state) => str_repeat('★', $state)),
                TextColumn::make('comment')->label('Komentar')->wrap()->limit(200)->placeholder('-'),
                TextColumn::make('status')->badge()->formatStateUsing(fn (ReviewStatus $state) => $state->value),
                TextColumn::make('open_reports_count')->label('Laporan terbuka')->badge()->color(fn (int $state) => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('created_at')->label('Ditulis')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options([ReviewStatus::Published->value => 'published', ReviewStatus::Hidden->value => 'hidden']),
                Filter::make('reported')->label('Ada laporan terbuka')
                    ->query(fn (Builder $q) => $q->whereHas('reports', fn ($r) => $r->where('status', ReportStatus::Open->value))),
            ])
            ->recordActions([
                Action::make('hide')->label('Sembunyikan')->color('danger')
                    ->visible(fn (Review $record) => $record->status === ReviewStatus::Published && (auth()->user()?->can('moderate', $record) ?? false))
                    ->schema([Textarea::make('reason')->label('Alasan (terlihat oleh profesional)')->required()->minLength(10)->maxLength(500)])
                    ->action(function (Review $record, array $data): void {
                        app(Reviews::class)->hide($record, (string) auth()->id(), (string) $data['reason']);
                        Notification::make()->title('Ulasan disembunyikan')->success()->send();
                    }),
                Action::make('restore')->label('Tampilkan lagi')
                    ->visible(fn (Review $record) => $record->status === ReviewStatus::Hidden && (auth()->user()?->can('moderate', $record) ?? false))
                    ->schema([Textarea::make('reason')->label('Alasan')->required()->minLength(10)->maxLength(500)])
                    ->action(function (Review $record, array $data): void {
                        app(Reviews::class)->restore($record, (string) auth()->id(), (string) $data['reason']);
                        Notification::make()->title('Ulasan ditampilkan lagi')->success()->send();
                    }),
                Action::make('dismissReports')->label('Tolak laporan')->color('gray')->requiresConfirmation()
                    ->visible(fn (Review $record) => ($record->getAttribute('open_reports_count') ?? 0) > 0 && (auth()->user()?->can('moderate', $record) ?? false))
                    ->action(function (Review $record): void {
                        app(Reviews::class)->dismissReports($record, (string) auth()->id());
                        Notification::make()->title('Laporan ditutup; ulasan tetap tampil')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListReviews::route('/')];
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Articles;

use App\Filament\Admin\Resources\Articles\Pages\ManageArticles;
use App\Modules\Content\Application\Editorial;
use App\Modules\Content\Domain\ArticleStatus;
use App\Modules\Content\Models\Article;
use App\Modules\Content\Models\ContentCategory;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Shared\Exceptions\DomainProblem;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** 10.1: articles go draft → professional review → approved → published. Reviewed text is frozen. */
final class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    public static function getModelLabel(): string
    {
        return __('Artikel');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Artikel');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('category_id')->label('Kategori')->required()
                ->options(fn () => ContentCategory::query()->orderBy('sort')->get()->mapWithKeys(fn (ContentCategory $c) => [$c->id => $c->name('id')])->all()),
            Select::make('locale')->label('Bahasa')->required()->options(['id' => 'Indonesia', 'en' => 'English'])->default('id'),
            TextInput::make('country_code')->label('Hanya untuk negara (kosong = semua)')->length(2)
                ->dehydrateStateUsing(fn (?string $state) => $state === null || $state === '' ? null : strtoupper($state)),
            TextInput::make('slug')->label('Slug')->required()->maxLength(120)->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/'),
            TextInput::make('title')->label('Judul')->required()->maxLength(150)->columnSpanFull(),
            Textarea::make('summary')->label('Ringkasan')->required()->maxLength(300)->columnSpanFull(),
            MarkdownEditor::make('body')->label('Isi')->required()->maxLength(60000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->limit(60),
                TextColumn::make('locale')->label('Bahasa'),
                TextColumn::make('category.slug')->label('Kategori'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('review_note')->label('Catatan peninjau')->limit(60)->placeholder('-'),
                TextColumn::make('published_at')->label('Terbit')->dateTime()->placeholder('-'),
            ])
            ->filters([SelectFilter::make('status')->options(collect(ArticleStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])->all())])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([
                EditAction::make(),
                Action::make('submit')->label('Kirim ke peninjau')->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (Article $record) => $record->status->isEditable() && (auth()->user()?->can('update', $record) ?? false))
                    ->schema([Select::make('reviewer')->label('Profesional peninjau (terverifikasi)')->required()->searchable()
                        ->options(fn () => ProfessionalProfile::query()->where('verification_status', VerificationStatus::Verified->value)
                            ->orderBy('public_name')->limit(200)->pluck('public_name', 'id')->all())])
                    ->action(fn (Article $record, array $data) => self::run(fn () => app(Editorial::class)->submit($record, (string) auth()->id(), (string) $data['reviewer']), 'Dikirim ke peninjau')),
                Action::make('publish')->label('Terbitkan')->icon(Heroicon::OutlinedGlobeAlt)->requiresConfirmation()
                    ->visible(fn (Article $record) => $record->status === ArticleStatus::Approved && (auth()->user()?->can('viewAny', Article::class) ?? false))
                    ->action(fn (Article $record) => self::run(fn () => app(Editorial::class)->publish($record, (string) auth()->id()), 'Artikel terbit')),
                Action::make('archive')->label('Arsipkan')->color('gray')->requiresConfirmation()
                    ->visible(fn (Article $record) => ! in_array($record->status, [ArticleStatus::Archived, ArticleStatus::InReview], true) && (auth()->user()?->can('viewAny', Article::class) ?? false))
                    ->action(fn (Article $record) => self::run(fn () => app(Editorial::class)->archive($record, (string) auth()->id()), 'Artikel diarsipkan')),
            ]);
    }

    private static function run(\Closure $do, string $ok): void
    {
        try {
            $do();
            Notification::make()->title($ok)->success()->send();
        } catch (DomainProblem $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageArticles::route('/')];
    }
}

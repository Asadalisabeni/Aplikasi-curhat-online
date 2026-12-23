<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\NotificationTemplates;

use App\Filament\Admin\Resources\NotificationTemplates\Pages\ManageNotificationTemplates;
use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Notification\Domain\Channel;
use App\Modules\Notification\Domain\TemplateText;
use App\Modules\Notification\Models\NotificationTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * 9.4: admins change notification text per language and channel. Rules enforced here: push text has no
 * placeholders (lock screens); other channels may only use the placeholders the template already had.
 * Never write health or mental-health words into any template (privacy §1).
 */
final class NotificationTemplateResource extends Resource
{
    protected static ?string $model = NotificationTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    public static function getModelLabel(): string
    {
        return __('Template notifikasi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Template notifikasi');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('key')->label('Jenis')->searchable()->sortable(),
                TextColumn::make('locale')->label('Bahasa'),
                TextColumn::make('channel')->label('Kanal')->badge(),
                TextColumn::make('title')->label('Judul')->limit(40),
                TextColumn::make('body')->label('Isi')->limit(60),
                IconColumn::make('active')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('channel')->options(collect(Channel::cases())->mapWithKeys(fn ($c) => [$c->value => $c->value])->all()),
                SelectFilter::make('locale')->options(['id' => 'id', 'en' => 'en']),
            ])
            ->defaultSort('key')
            ->recordActions([
                Action::make('change')->label('Ubah teks')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (NotificationTemplate $record) => auth()->user()?->can('change', $record) ?? false)
                    ->fillForm(fn (NotificationTemplate $record) => ['title' => $record->title, 'body' => $record->body, 'active' => $record->active])
                    ->schema(fn (NotificationTemplate $record) => [
                        TextInput::make('title')->label('Judul')->required()->maxLength(150),
                        Textarea::make('body')->label('Isi')->required()->maxLength(2000)
                            ->helperText($record->channel === Channel::Push
                                ? 'Push tampil di layar kunci: tanpa nama, waktu, atau informasi kesehatan, dan tanpa placeholder.'
                                : 'Placeholder yang boleh dipakai: '.(implode(', ', array_map(fn ($p) => ':'.$p, TemplateText::placeholders($record->title.' '.$record->body))) ?: 'tidak ada')),
                        Toggle::make('active')->label('Aktif'),
                        Textarea::make('reason')->label('Alasan perubahan')->required()->minLength(10)->maxLength(500),
                    ])
                    ->action(function (NotificationTemplate $record, array $data): void {
                        $error = self::check($record, $data['title'], $data['body']);
                        if ($error !== null) {
                            Notification::make()->title($error)->danger()->send();

                            return;
                        }
                        $record->forceFill(['title' => $data['title'], 'body' => $data['body'], 'active' => (bool) $data['active'], 'updated_by' => (string) auth()->id()])->save();
                        app(AuditLogger::class)->record('notification_template.changed', (string) auth()->id(), 'notification_template', (string) $record->id,
                            ['key' => $record->key, 'locale' => $record->locale, 'channel' => $record->channel->value, 'reason' => $data['reason']]);
                        Notification::make()->title('Template diperbarui')->success()->send();
                    }),
            ]);
    }

    /** Null when the new text is acceptable, otherwise the reason it is not. */
    public static function check(NotificationTemplate $t, string $title, string $body): ?string
    {
        if (! TemplateText::allowedFor($t->channel, $title, $body)) {
            return 'Teks push tidak boleh memuat placeholder atau tanda titik dua.';
        }
        $allowed = TemplateText::placeholders($t->title.' '.$t->body);
        $unknown = array_diff(TemplateText::placeholders($title.' '.$body), $allowed);

        return $unknown === [] ? null : 'Placeholder tidak dikenal: '.implode(', ', array_map(fn ($p) => ':'.$p, $unknown));
    }

    public static function getPages(): array
    {
        return ['index' => ManageNotificationTemplates::route('/')];
    }
}

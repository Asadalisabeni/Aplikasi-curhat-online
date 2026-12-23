<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Articles\Pages;

use App\Filament\Admin\Resources\Articles\ArticleResource;
use App\Modules\Content\Domain\ArticleStatus;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

final class ManageArticles extends ManageRecords
{
    protected static string $resource = ArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->mutateDataUsing(fn (array $data) => $data + [
            'author_id' => (string) auth()->id(), 'status' => ArticleStatus::Draft->value,
        ])];
    }
}

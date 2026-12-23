<?php

declare(strict_types=1);

namespace App\Modules\Content;

use App\Modules\Content\Models\Article;
use App\Modules\Content\Policies\ArticlePolicy;
use App\Shared\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\Gate;

final class ContentServiceProvider extends ModuleServiceProvider
{
    protected function bootModule(): void
    {
        Gate::policy(Article::class, ArticlePolicy::class);
    }
}

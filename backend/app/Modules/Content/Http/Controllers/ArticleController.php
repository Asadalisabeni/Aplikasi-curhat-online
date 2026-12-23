<?php

declare(strict_types=1);

namespace App\Modules\Content\Http\Controllers;

use App\Modules\Content\Domain\ArticleStatus;
use App\Modules\Content\Models\Article;
use App\Modules\Content\Models\ContentCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public, read-only: published articles in the requested language, for all countries or the given one. */
final class ArticleController
{
    public function categories(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        return new JsonResponse(['data' => ContentCategory::query()->where('active', true)->orderBy('sort')->get()
            ->map(fn (ContentCategory $c) => ['slug' => $c->slug, 'name' => $c->name($locale)])->values()]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['category' => ['nullable', 'string', 'max:64'], 'country' => ['nullable', 'string', 'size:2'], 'q' => ['nullable', 'string', 'max:100']]);
        $query = $this->published($request)->with('category')->orderByDesc('published_at')->orderBy('id');
        if ($request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->string('category')->toString()));
        }
        if ($request->filled('q')) {
            $term = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('summary', 'like', $term));
        }
        $page = $query->paginate(20);

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (Article $a) => $this->card($a))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $article = $this->published($request)->with('category')->where('slug', $slug)->firstOrFail();

        return new JsonResponse(['data' => $this->card($article) + ['body' => $article->body, 'body_format' => 'markdown', 'professionally_reviewed' => true]]);
    }

    /** @return Builder<Article> */
    private function published(Request $request): Builder
    {
        $country = $request->filled('country') ? strtoupper($request->string('country')->toString()) : null;

        return Article::query()->where('status', ArticleStatus::Published->value)->where('locale', $this->locale($request))
            ->where(fn ($q) => $q->whereNull('country_code')->when($country !== null, fn ($w) => $w->orWhere('country_code', $country)));
    }

    /** @return array<string, mixed> */
    private function card(Article $a): array
    {
        return [
            'slug' => $a->slug, 'title' => $a->title, 'summary' => $a->summary, 'locale' => $a->locale,
            'category' => ['slug' => $a->category->slug, 'name' => $a->category->name($a->locale)],
            'published_at' => $a->published_at?->toIso8601String(),
        ];
    }

    private function locale(Request $request): string
    {
        $locale = $request->query('locale');

        return is_string($locale) && in_array($locale, ['id', 'en'], true) ? $locale : app()->getLocale();
    }
}

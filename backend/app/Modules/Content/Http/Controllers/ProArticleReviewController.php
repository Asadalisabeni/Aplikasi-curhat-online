<?php

declare(strict_types=1);

namespace App\Modules\Content\Http\Controllers;

use App\Modules\Content\Application\Editorial;
use App\Modules\Content\Domain\ArticleStatus;
use App\Modules\Content\Models\Article;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A verified professional reviews the articles assigned to them. */
final class ProArticleReviewController
{
    public function __construct(private readonly ProfessionalDirectory $professionals, private readonly Editorial $editorial) {}

    public function index(Request $request): JsonResponse
    {
        $pro = $this->professionals->findByUserId((string) $request->user()?->getAuthIdentifier());
        $articles = $pro === null ? collect() : Article::query()->where('reviewer_professional_id', $pro->id)
            ->where('status', ArticleStatus::InReview->value)->orderBy('updated_at')->limit(50)->get();

        return new JsonResponse(['data' => $articles->map(fn (Article $a) => [
            'id' => $a->id, 'title' => $a->title, 'summary' => $a->summary, 'body' => $a->body, 'body_format' => 'markdown',
            'locale' => $a->locale, 'submitted_at' => $a->updated_at->toIso8601String(),
        ])->values()]);
    }

    public function decide(Request $request, string $articleId): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,request_changes'], 'note' => ['nullable', 'string', 'max:1000']]);
        $article = Article::query()->findOrFail($articleId);
        $done = $this->editorial->review($article, (string) $request->user()?->getAuthIdentifier(), $data['decision'] === 'approve', $data['note'] ?? null);

        return new JsonResponse(['data' => ['id' => $done->id, 'status' => $done->status->value]]);
    }
}

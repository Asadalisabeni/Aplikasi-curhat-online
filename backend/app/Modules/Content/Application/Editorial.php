<?php

declare(strict_types=1);

namespace App\Modules\Content\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Content\Domain\ArticleStatus as S;
use App\Modules\Content\Models\Article;
use App\Modules\Identity\Contracts\UserDirectory;
use App\Modules\Identity\Domain\Permission;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Professional\Contracts\ProfessionalDirectory;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;

/**
 * Editorial workflow (10.1): draft → in review by a verified professional → approved → published.
 * The reviewer is never the author; published text is frozen (a change means a new article).
 */
final class Editorial
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly ProfessionalDirectory $professionals,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
    ) {}

    public function submit(Article $article, string $actorId, string $reviewerProfessionalId): Article
    {
        $this->requireEditor($actorId);
        $reviewer = $this->professionals->find($reviewerProfessionalId);
        if ($reviewer === null || ! $reviewer->isVerified) {
            throw new DomainProblem('reviewer-not-verified', __('content.reviewer_not_verified'), 422);
        }
        if ($reviewer->userId === $article->author_id) {
            throw new DomainProblem('four-eyes', __('content.reviewer_is_author'), 422);
        }

        return $this->move($article, [S::Draft, S::ChangesRequested], S::InReview, $actorId, 'article.submitted', function (Article $a) use ($reviewer): void {
            $a->forceFill(['reviewer_professional_id' => $reviewer->id, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null]);
            $this->notifier->notify($reviewer->userId, 'content.review_requested', 'article:'.$a->id.':review:'.now()->timestamp, [], ['article_id' => $a->id]);
        });
    }

    /** The assigned professional approves (optionally with a note) or requests changes (note required). */
    public function review(Article $article, string $professionalUserId, bool $approve, ?string $note): Article
    {
        $article = Article::query()->findOrFail($article->id); // the caller's copy may predate the assignment
        $pro = $this->professionals->findByUserId($professionalUserId);
        if ($pro === null || ! $pro->isVerified || $article->reviewer_professional_id !== $pro->id) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        if (! $approve && ($note === null || mb_strlen(trim($note)) < 10)) {
            throw new DomainProblem('note-required', __('content.note_required'), 422);
        }

        return $this->move($article, [S::InReview], $approve ? S::Approved : S::ChangesRequested, $professionalUserId,
            $approve ? 'article.approved' : 'article.changes_requested',
            fn (Article $a) => $a->forceFill(['reviewed_by' => $professionalUserId, 'reviewed_at' => now(), 'review_note' => $note]));
    }

    public function publish(Article $article, string $actorId): Article
    {
        $this->requireEditor($actorId);

        return $this->move($article, [S::Approved], S::Published, $actorId, 'article.published',
            fn (Article $a) => $a->forceFill(['published_by' => $actorId, 'published_at' => now()]));
    }

    public function archive(Article $article, string $actorId): Article
    {
        $this->requireEditor($actorId);

        return $this->move($article, [S::Draft, S::ChangesRequested, S::Approved, S::Published], S::Archived, $actorId, 'article.archived', fn () => null);
    }

    /** @param  list<S>  $from */
    private function move(Article $article, array $from, S $to, string $actorId, string $action, \Closure $apply): Article
    {
        return DB::transaction(function () use ($article, $from, $to, $actorId, $action, $apply): Article {
            $locked = Article::query()->lockForUpdate()->findOrFail($article->id);
            if (! in_array($locked->status, $from, true)) {
                throw new DomainProblem('invalid-transition', __('content.invalid_transition'), 409);
            }
            $previous = $locked->status;
            $apply($locked);
            $locked->status = $to;
            $locked->save();
            $this->audit->record($action, $actorId, 'article', $locked->id, ['from' => $previous->value]);

            return $locked;
        });
    }

    private function requireEditor(string $actorId): void
    {
        if (! $this->users->hasPermission($actorId, Permission::ContentManage)) {
            throw new DomainProblem('forbidden', __('problems.forbidden'), 403);
        }
    }
}

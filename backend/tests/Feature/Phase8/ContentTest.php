<?php

// Articles (10.1): draft → review by a verified professional → approved → published.

use App\Filament\Admin\Resources\Articles\Pages\ManageArticles;
use App\Modules\Content\Application\Editorial;
use App\Modules\Content\Models\Article;
use App\Modules\Content\Models\ContentCategory;
use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());
    $this->admin = User::factory()->create()->assignRole('admin');
});

function draftArticle(User $author, array $overrides = []): Article
{
    return Article::query()->create($overrides + [
        'category_id' => ContentCategory::query()->where('slug', 'sleep')->value('id'), 'locale' => 'id',
        'slug' => 'tidur-lebih-nyenyak', 'title' => 'Tidur lebih nyenyak', 'summary' => 'Kebiasaan kecil sebelum tidur.',
        'body' => "## Mulai dari jadwal\n\nBangun di jam yang sama setiap hari.", 'status' => 'draft', 'author_id' => $author->id,
    ]);
}

it('publishes only after the assigned verified professional approves', function () {
    $pro = bookableProfessional($this);
    $editorial = app(Editorial::class);
    $article = draftArticle($this->admin);

    $this->getJson('/api/v1/articles?locale=id')->assertOk()->assertJsonCount(0, 'data');
    $editorial->submit($article, $this->admin->id, $pro['profile']->id);
    expect(fn () => $editorial->publish($article, $this->admin->id))->toThrow(DomainProblem::class); // not reviewed yet

    $this->actingAs($pro['user'], 'sanctum')->getJson('/api/v1/pro/article-reviews')->assertOk()->assertJsonPath('data.0.id', $article->id);
    $this->actingAs($pro['user'], 'sanctum')->postJson("/api/v1/pro/article-reviews/{$article->id}", ['decision' => 'request_changes'], ['Idempotency-Key' => idempotencyKey()])
        ->assertStatus(422);
    $this->actingAs($pro['user'], 'sanctum')->postJson("/api/v1/pro/article-reviews/{$article->id}", ['decision' => 'approve'], ['Idempotency-Key' => idempotencyKey()])
        ->assertOk()->assertJsonPath('data.status', 'approved');

    $editorial->publish($article, $this->admin->id);
    $this->getJson('/api/v1/articles?locale=id&category=sleep')->assertOk()->assertJsonPath('data.0.slug', 'tidur-lebih-nyenyak');
    $this->getJson('/api/v1/articles/tidur-lebih-nyenyak?locale=id')->assertOk()
        ->assertJsonPath('data.professionally_reviewed', true)->assertJsonPath('data.body_format', 'markdown');
    $this->getJson('/api/v1/articles?locale=en')->assertJsonCount(0, 'data');
});

it('sends changes back to the editor, who can edit again before resubmitting', function () {
    $pro = bookableProfessional($this);
    $editorial = app(Editorial::class);
    $article = draftArticle($this->admin);
    $editorial->submit($article, $this->admin->id, $pro['profile']->id);
    $editorial->review($article, $pro['user']->id, false, 'Tambahkan kapan harus mencari bantuan.');

    $article->refresh()->forceFill(['body' => $article->body."\n\nBila sulit tidur lebih dari 2 minggu, bicarakan dengan profesional."])->save();
    $editorial->submit($article, $this->admin->id, $pro['profile']->id);
    expect($article->fresh()->status->value)->toBe('in_review')->and($article->fresh()->review_note)->toBeNull();
});

it('refuses unverified reviewers and reviews by anyone but the assigned professional', function () {
    $unverified = submittedProfessional($this);
    $editorial = app(Editorial::class);
    $article = draftArticle($this->admin);
    expect(fn () => $editorial->submit($article, $this->admin->id, $unverified['profile']->id))->toThrow(DomainProblem::class);

    $pro = bookableProfessional($this);
    $other = bookableProfessional($this, ['public_name' => 'Peninjau Lain']);
    $editorial->submit($article, $this->admin->id, $pro['profile']->id);
    $this->actingAs($other['user'], 'sanctum')->postJson("/api/v1/pro/article-reviews/{$article->id}", ['decision' => 'approve'], ['Idempotency-Key' => idempotencyKey()])
        ->assertNotFound();
    $this->actingAs(User::factory()->create(), 'sanctum')->postJson("/api/v1/pro/article-reviews/{$article->id}", ['decision' => 'approve'], ['Idempotency-Key' => idempotencyKey()])
        ->assertNotFound();
});

it('freezes reviewed text and never deletes articles', function () {
    $pro = bookableProfessional($this);
    $editorial = app(Editorial::class);
    $article = draftArticle($this->admin);
    $editorial->submit($article, $this->admin->id, $pro['profile']->id);

    expect(fn () => $article->refresh()->forceFill(['body' => 'diubah'])->save())->toThrow(LogicException::class)
        ->and(fn () => $article->delete())->toThrow(LogicException::class);

    if (DB::getDriverName() === 'pgsql') {
        expect(fn () => DB::transaction(fn () => DB::table('articles')->where('id', $article->id)->update(['status' => 'published'])))
            ->toThrow(QueryException::class); // no recorded review
    }
});

it('shows the editorial page to admins only', function () {
    $this->actingAs($this->admin, 'web');
    Livewire::test(ManageArticles::class)->assertOk()->assertActionVisible('create');

    $this->actingAs(User::factory()->create()->assignRole('moderator'), 'web');
    Livewire::test(ManageArticles::class)->assertForbidden();
});

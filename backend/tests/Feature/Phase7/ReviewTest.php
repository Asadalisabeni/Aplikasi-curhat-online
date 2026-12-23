<?php

// Critical business test #11: the client can review after the consultation (DL-006).

use App\Filament\Admin\Resources\Reviews\Pages\ListReviews;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Review\Models\Review;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->s = sessionWithClinicalData($this);
    $this->url = '/api/v1/appointments/'.$this->s['appointment']->id.'/review';
});

function review($test, array $body = ['rating' => 5, 'comment' => 'Sangat membantu dan sabar.'])
{
    return $test->actingAs($test->s['client'], 'sanctum')->postJson($test->url, $body, ['Idempotency-Key' => idempotencyKey()]);
}

it('lets the client review a completed consultation, shown anonymously (#11)', function () {
    review($this)->assertStatus(409); // session not finished yet
    completeConsultation($this, $this->s);

    review($this)->assertCreated()->assertJsonPath('data.rating', 5);
    $this->getJson($this->url)->assertOk()->assertJsonPath('data.comment', 'Sangat membantu dan sabar.');

    $public = $this->getJson('/api/v1/professionals/'.$this->s['pro']['profile']->id.'/reviews')->assertOk()
        ->assertJsonPath('summary.count', 1)->assertJsonPath('summary.average', 5)
        ->assertJsonPath('data.0.author', fn ($a) => in_array($a, ['Klien terverifikasi', 'Verified client'], true));
    expect($public->getContent())->not->toContain($this->s['client']->id)->not->toContain($this->s['appointment']->id);

    $this->getJson('/api/v1/professionals/'.$this->s['pro']['profile']->id)->assertJsonPath('data.rating.count', 1)->assertJsonPath('data.rating.average', 5);
    $this->getJson('/api/v1/professionals')->assertJsonPath('data.0.rating.count', 1);
    expect(AuditLog::query()->where('action', 'review.submitted')->sole()->context)->not->toHaveKey('comment');
});

it('allows one review per appointment, by its client only, within the window', function () {
    completeConsultation($this, $this->s);
    $this->actingAs(User::factory()->create(), 'sanctum')->postJson($this->url, ['rating' => 1], ['Idempotency-Key' => idempotencyKey()])->assertNotFound();
    $this->actingAs($this->s['pro']['user'], 'sanctum')->postJson($this->url, ['rating' => 5], ['Idempotency-Key' => idempotencyKey()])->assertNotFound();
    review($this, ['rating' => 6])->assertUnprocessable();
    review($this, ['rating' => 4])->assertCreated();
    review($this, ['rating' => 1])->assertStatus(409);

    expect(Review::query()->sole()->rating)->toBe(4);
});

it('closes reviews after 14 days', function () {
    completeConsultation($this, $this->s);
    $this->travel(15)->days();
    review($this)->assertStatus(409)->assertJsonPath('type', fn ($t) => str_ends_with($t, 'review-window-closed'));
});

it('lets the professional report a review and a moderator hide it, which removes it from the rating', function () {
    completeConsultation($this, $this->s);
    $id = review($this, ['rating' => 1, 'comment' => 'Nomor HP terapis 0812xxxx'])->json('data.id');
    $pro = $this->s['pro']['user'];
    $this->actingAs($pro, 'sanctum')->postJson('/api/v1/pro/reviews/'.$id.'/report', ['reason' => 'Memuat data pribadi saya'], ['Idempotency-Key' => idempotencyKey()])->assertCreated();
    $this->postJson('/api/v1/pro/reviews/'.$id.'/report', ['reason' => 'Memuat data pribadi saya'], ['Idempotency-Key' => idempotencyKey()])->assertStatus(409);

    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->create()->assignRole('moderator'), 'web');
    $review = Review::query()->sole();
    Livewire::test(ListReviews::class)->assertCanSeeTableRecords([$review])
        ->callTableAction('hide', $review, ['reason' => 'Memuat data pribadi'])->assertHasNoTableActionErrors();

    expect($review->refresh()->status->value)->toBe('hidden');
    $this->getJson('/api/v1/professionals/'.$this->s['pro']['profile']->id.'/reviews')->assertJsonCount(0, 'data')->assertJsonPath('summary.count', 0);
    $this->actingAs($pro, 'sanctum')->getJson('/api/v1/pro/reviews')->assertJsonPath('data.0.status', 'hidden')->assertJsonPath('data.0.moderation_reason', 'Memuat data pribadi');
});

it('keeps review moderation to moderators', function (string $role) {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->create()->assignRole($role), 'web');
    Livewire::test(ListReviews::class)->assertForbidden();
})->with(['admin', 'customer_support', 'finance_admin', 'super_admin', 'clinical_safety_officer']);

it('never deletes or edits a review', function () {
    completeConsultation($this, $this->s);
    review($this)->assertCreated();
    $r = Review::query()->sole();
    expect(fn () => $r->delete())->toThrow(LogicException::class)
        ->and(fn () => $r->forceFill(['rating' => 1])->save())->toThrow(LogicException::class);
});

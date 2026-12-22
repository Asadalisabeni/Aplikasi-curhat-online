<?php

// Critical business test #4: users can search for professionals.

use App\Modules\Settings\Contracts\FeatureFlags;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(marketplaceNow());

    $this->rina = bookableProfessional($this);
    $this->budi = bookableProfessional($this, [
        'category' => 'counselor', 'public_name' => 'Budi Santoso, M.Pd., Konselor', 'bio' => 'Konselor karier dan relasi kerja.',
        'years_experience' => 12, 'languages' => ['id', 'jv'], 'specializations' => ['career_work', 'stress_burnout'],
    ], [['method' => 'chat', 'duration_min' => 45, 'price_minor' => 8000000]]);
    $this->pending = submittedProfessional($this, ['public_name' => 'Belum Terverifikasi, Psikolog']);
});

it('lists only verified professionals who accept bookings', function () {
    $ids = collect($this->getJson('/api/v1/professionals')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($this->rina['profile']->id, $this->budi['profile']->id)
        ->not->toContain($this->pending['profile']->id);
});

it('searches by name or bio, case-insensitively', function () {
    $this->getJson('/api/v1/professionals?q=KARIER')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->budi['profile']->id);
});

it('filters by category, specialization, method, language and price', function () {
    $only = fn (string $query) => collect($this->getJson('/api/v1/professionals?'.$query)->assertOk()->json('data'))->pluck('id')->all();

    expect($only('category=counselor'))->toBe([$this->budi['profile']->id])
        ->and($only('specialization=anxiety'))->toBe([$this->rina['profile']->id])
        ->and($only('method=video'))->toBe([$this->rina['profile']->id])
        ->and($only('language=jv'))->toBe([$this->budi['profile']->id])
        ->and($only('max_price=9000000'))->toBe([$this->budi['profile']->id])
        // method and price must match the same offering: Rina's video costs 25,000,000.
        ->and($only('method=video&max_price=20000000'))->toBe([]);
});

it('sorts by lowest price and by experience', function () {
    expect(collect($this->getJson('/api/v1/professionals?sort=price_asc')->json('data'))->pluck('id')->all())
        ->toBe([$this->budi['profile']->id, $this->rina['profile']->id])
        ->and(collect($this->getJson('/api/v1/professionals?sort=experience')->json('data'))->pluck('id')->first())
        ->toBe($this->budi['profile']->id);
});

it('shows a public profile without account identifiers or credentials', function () {
    $response = $this->getJson('/api/v1/professionals/'.$this->rina['profile']->id)->assertOk()
        ->assertJsonPath('data.verified', true)
        ->assertJsonPath('data.category.code', 'psychologist');

    $json = $response->getContent();
    expect($json)->not->toContain($this->rina['user']->id)
        ->not->toContain($this->rina['user']->email)
        ->not->toContain('SIPP');
});

it('hides unverified profiles from the detail endpoint', function () {
    $this->getJson('/api/v1/professionals/'.$this->pending['profile']->id)->assertNotFound();
});

it('hides professionals of a category that is switched off', function () {
    app(FeatureFlags::class)->set('professional_category.counselor', false, null, null);

    $ids = collect($this->getJson('/api/v1/professionals')->json('data'))->pluck('id');
    expect($ids)->not->toContain($this->budi['profile']->id);
    expect(collect($this->getJson('/api/v1/categories')->json('data'))->pluck('code')->all())->toBe(['psychologist']);
});

it('lists categories open under DL-001 and the specializations', function () {
    expect(collect($this->getJson('/api/v1/categories')->assertOk()->json('data'))->pluck('code')->all())
        ->toBe(['psychologist', 'counselor']);
    $this->getJson('/api/v1/specializations')->assertOk()->assertJsonFragment(['code' => 'anxiety']);
});

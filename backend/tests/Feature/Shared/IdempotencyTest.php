<?php

use App\Modules\Identity\Models\User;
use App\Shared\Idempotency\IdempotencyKey;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->calls = 0;
    Route::post('/api/v1/_test/orders', function () {
        $this->calls++;

        return response()->json(['order' => $this->calls], 201);
    })->middleware(['api', 'idempotent']);
    Route::post('/api/v1/_test/boom', fn () => abort(500))->middleware(['api', 'idempotent']);
});

$key = 'test-key-0123456789abcdef';

it('requires an idempotency key', function () {
    $this->postJson('/api/v1/_test/orders', ['amount' => 1])
        ->assertStatus(400)->assertJsonPath('type', config('app.url').'/problems/idempotency-key-required');
});

it('replays the first response instead of executing twice', function () use ($key) {
    $first = $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertCreated();
    $second = $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertCreated();

    expect($this->calls)->toBe(1)
        ->and($second->json())->toBe($first->json())
        ->and($second->headers->get('Idempotent-Replayed'))->toBe('true');
});

it('rejects the same key with a different body', function () use ($key) {
    $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertCreated();
    $this->postJson('/api/v1/_test/orders', ['amount' => 2], ['Idempotency-Key' => $key])
        ->assertStatus(422)->assertJsonPath('type', config('app.url').'/problems/idempotency-key-reused');
});

it('reports a request still in progress', function () use ($key) {
    IdempotencyKey::query()->create([
        'scope' => 'ip:127.0.0.1', 'key' => $key, 'status' => 'processing',
        'request_hash' => hash('sha256', 'POST|api/v1/_test/orders|{"amount":1}'), 'expires_at' => now()->addHour(),
    ]);

    $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertStatus(409);
});

it('scopes keys per user so users cannot collide', function () use ($key) {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $this->actingAs($a, 'sanctum')->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertCreated();
    $this->actingAs($b, 'sanctum')->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertCreated();

    expect($this->calls)->toBe(2);
});

it('does not store server errors, so the client can retry', function () use ($key) {
    $this->postJson('/api/v1/_test/boom', [], ['Idempotency-Key' => $key])->assertStatus(500);

    expect(IdempotencyKey::query()->count())->toBe(0);
});

it('stores replayable responses encrypted', function () use ($key) {
    $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key]);

    expect(DB::table('idempotency_keys')->value('response_body'))->not->toContain('order');
});

it('lets keys expire after 24 hours', function () use ($key) {
    $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key]);
    $this->travel(25)->hours();
    $this->postJson('/api/v1/_test/orders', ['amount' => 1], ['Idempotency-Key' => $key])->assertCreated();

    expect($this->calls)->toBe(2);
});

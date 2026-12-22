<?php

declare(strict_types=1);

namespace App\Shared\Idempotency;

use App\Shared\Exceptions\DomainProblem;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an Idempotency-Key header and replays the first response for retries of the same request.
 * Mandatory for every endpoint that creates orders, payments, refunds, withdrawals or appointments
 * (docs/02-architecture/api-architecture.md §1).
 *
 * - same key + same request  → stored response replayed (header Idempotent-Replayed: true)
 * - same key + other request → 422
 * - same key still running   → 409
 * - 5xx responses are not stored, so the client may retry.
 */
final class EnsureIdempotency
{
    public const TTL_HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->headers->get('Idempotency-Key', '');
        if (preg_match('/^[A-Za-z0-9\-_]{16,128}$/', $key) !== 1) {
            throw new DomainProblem('idempotency-key-required', __('problems.idempotency_key_required'), 400);
        }

        $scope = $request->user() !== null
            ? 'user:'.$request->user()->getAuthIdentifier()
            : 'ip:'.$request->ip();
        $hash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        $existing = IdempotencyKey::query()->where('scope', $scope)->where('key', $key)
            ->where('expires_at', '>', now())->first();

        if ($existing !== null) {
            return $this->resolveExisting($existing, $hash);
        }

        IdempotencyKey::query()->where('scope', $scope)->where('key', $key)->where('expires_at', '<=', now())->delete();

        try {
            $record = IdempotencyKey::query()->create([
                'scope' => $scope,
                'key' => $key,
                'request_hash' => $hash,
                'status' => 'processing',
                'expires_at' => now()->addHours(self::TTL_HOURS),
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request with the same key won the race.
            throw new DomainProblem('idempotency-request-in-progress', __('problems.idempotency_in_progress'), 409);
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $record->delete();
            throw $e;
        }

        if ($response->getStatusCode() >= 500) {
            $record->delete();

            return $response;
        }

        $record->forceFill([
            'status' => 'completed',
            'response_status' => $response->getStatusCode(),
            'response_body' => (string) $response->getContent(),
            'response_content_type' => $response->headers->get('Content-Type'),
        ])->save();

        return $response;
    }

    private function resolveExisting(IdempotencyKey $existing, string $hash): Response
    {
        if (! hash_equals($existing->request_hash, $hash)) {
            throw new DomainProblem('idempotency-key-reused', __('problems.idempotency_key_reused'), 422);
        }

        if ($existing->status !== 'completed') {
            throw new DomainProblem('idempotency-request-in-progress', __('problems.idempotency_in_progress'), 409);
        }

        return new Response((string) $existing->response_body, (int) $existing->response_status, [
            'Content-Type' => $existing->getAttribute('response_content_type') ?? 'application/json',
            'Idempotent-Replayed' => 'true',
        ]);
    }
}

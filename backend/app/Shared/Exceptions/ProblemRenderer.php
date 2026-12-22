<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders API errors as RFC 9457 application/problem+json.
 * Never exposes internal messages for unexpected errors outside debug mode.
 */
final class ProblemRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$status, $type, $title, $detail, $errors] = match (true) {
            $e instanceof DomainProblem => [$e->status, $e->type, $e->title, $e->getMessage(), $e->errors],
            $e instanceof ValidationException => [422, 'validation-failed', __('problems.validation_failed'), null, $e->errors()],
            $e instanceof AuthenticationException => [401, 'unauthenticated', __('problems.unauthenticated'), null, []],
            $e instanceof AuthorizationException => [403, 'forbidden', __('problems.forbidden'), null, []],
            $e instanceof ModelNotFoundException => [404, 'not-found', __('problems.not_found'), null, []],
            $e instanceof HttpExceptionInterface => [
                $e->getStatusCode(),
                match ($e->getStatusCode()) {
                    403 => 'forbidden', 404 => 'not-found', 405 => 'method-not-allowed', 429 => 'too-many-requests',
                    default => 'http-error',
                },
                match ($e->getStatusCode()) {
                    403 => __('problems.forbidden'), 404 => __('problems.not_found'), 429 => __('problems.too_many_requests'),
                    default => __('problems.http_error'),
                },
                null,
                [],
            ],
            default => [500, 'internal-error', __('problems.internal_error'), config('app.debug') ? $e->getMessage() : null, []],
        };

        $body = array_filter([
            'type' => rtrim((string) config('app.url'), '/').'/problems/'.$type,
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'errors' => $errors ?: null,
            'request_id' => $request->attributes->get('request_id'),
        ], fn ($v) => $v !== null);

        $headers = ['Content-Type' => 'application/problem+json'];
        if ($e instanceof HttpExceptionInterface) {
            $headers = array_merge($e->getHeaders(), $headers);
        }

        return new JsonResponse($body, $status, $headers);
    }
}

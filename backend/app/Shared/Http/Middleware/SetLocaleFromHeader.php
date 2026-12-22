<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the response language from Accept-Language among supported locales.
 */
final class SetLocaleFromHeader
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var list<string> $supported */
        $supported = config('app.supported_locales', ['id', 'en']);
        $preferred = $request->getPreferredLanguage($supported);

        if ($preferred !== null) {
            app()->setLocale($preferred);
        }

        return $next($request);
    }
}

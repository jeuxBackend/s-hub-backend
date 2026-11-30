<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the language for this request (see App\Support\Locale::fromRequest)
 * so every response message is translated, and tells the client which
 * language was used.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $fromParam = Locale::fromParam($request);
        $request->attributes->set('locale_explicit', $fromParam !== null);
        app()->setLocale($fromParam ?? Locale::fromHeader($request) ?? Locale::default());

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}

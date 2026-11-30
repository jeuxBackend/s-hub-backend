<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after authentication. When the request did not name a language, the
 * signed-in account's saved language is used.
 */
class ApplyUserLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->attributes->get('locale_explicit')) {
            $saved = Locale::normalize($request->user()?->locale ?? null);
            if ($saved) {
                app()->setLocale($saved);
            }
        }

        return $next($request);
    }
}

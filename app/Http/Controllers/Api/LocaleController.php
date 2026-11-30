<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Locale;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    /**
     * Public: the languages the API speaks, for the "Select Language" screen.
     */
    public function index()
    {
        $languages = collect(config('locales.supported'))
            ->map(fn (array $info, string $code) => ['code' => $code] + $info)
            ->values();

        return $this->successResponse([
            'default' => Locale::default(),
            'current' => app()->getLocale(),
            'languages' => $languages,
        ], 'Languages retrieved successfully');
    }

    /**
     * Signed-in account (any role, school or admin side) saves its language.
     * It is then used for notifications and whenever a request names none.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(Locale::supported())],
        ]);

        $user = $request->user();
        $user->locale = $validated['locale'];
        $user->save();

        // Answer in the language that was just chosen.
        app()->setLocale($validated['locale']);

        return $this->successResponse(
            ['locale' => $user->locale] + config('locales.supported.' . $user->locale),
            'Language updated successfully'
        );
    }
}

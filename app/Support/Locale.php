<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * One place that knows which languages the API speaks and how to pick one.
 */
class Locale
{
    public static function supported(): array
    {
        return array_keys(config('locales.supported', []));
    }

    public static function default(): string
    {
        return config('locales.default', 'en');
    }

    /**
     * "fr", "FR", "fr-FR", "pt_BR" -> "fr" / "pt". Null when not supported.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $code = strtolower(trim($value));
        $code = preg_split('/[-_]/', $code)[0] ?? '';

        return in_array($code, self::supported(), true) ? $code : null;
    }

    /**
     * Language order for a request:
     *   1. `locale` parameter (query or body)  - the caller asked for it now
     *   2. the signed-in account's saved language (ApplyUserLocale, after login)
     *   3. Accept-Language header (best supported entry, by q-value)
     *   4. the default (English)
     * The header ranks below the saved language on purpose: browsers send it
     * automatically, so it must not override a language the user chose.
     */
    public static function fromParam(Request $request): ?string
    {
        return self::normalize($request->input('locale'));
    }

    public static function fromHeader(Request $request): ?string
    {
        return self::fromAcceptLanguage($request->header('Accept-Language'));
    }

    /**
     * Language to use when writing to a specific account (notifications):
     * that account's saved language, else the default.
     */
    public static function forAccount($account): string
    {
        return self::normalize($account->locale ?? null) ?? self::default();
    }

    private static function fromAcceptLanguage(?string $header): ?string
    {
        if (!$header) {
            return null;
        }

        $candidates = [];
        foreach (explode(',', $header) as $position => $part) {
            $bits = explode(';', trim($part));
            $code = self::normalize($bits[0] ?? null);
            if ($code === null) {
                continue;
            }

            $q = 1.0;
            foreach (array_slice($bits, 1) as $param) {
                if (preg_match('/^\s*q=([0-9.]+)\s*$/i', $param, $m)) {
                    $q = (float) $m[1];
                }
            }

            $candidates[] = ['code' => $code, 'q' => $q, 'pos' => $position];
        }

        if (!$candidates) {
            return null;
        }

        usort($candidates, fn ($a, $b) => [$b['q'], $a['pos']] <=> [$a['q'], $b['pos']]);

        return $candidates[0]['code'];
    }
}

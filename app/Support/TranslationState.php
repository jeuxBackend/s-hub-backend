<?php

namespace App\Support;

/**
 * Switches shared by every model that uses HasTranslations.
 */
class TranslationState
{
    /** > 0 while something needs the original text (PDF building). */
    public static int $paused = 0;

    /** Tests / tinker: read translations outside an HTTP request. */
    public static bool $forceRead = false;

    public static function withoutTranslation(callable $callback)
    {
        self::$paused++;
        try {
            return $callback();
        } finally {
            self::$paused--;
        }
    }
}

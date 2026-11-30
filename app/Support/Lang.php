<?php

namespace App\Support;

/**
 * Translate text for a specific recipient (push / in-app notifications are
 * created in jobs, commands and other users' requests, so the current request
 * language is not the right one).
 *
 *   Lang::t("Fee reminder", [], $parent)
 *   Lang::t("A new assignment ':assignment' was added for :student.", ['assignment' => $a, 'student' => $s], $parent)
 *
 * The English sentence is the translation key (lang/{code}.json). Use
 * :placeholders for anything that changes. A missing translation falls back to
 * the English sentence, so a notification is never lost.
 */
class Lang
{
    /**
     * @param  \App\Models\User|\App\Models\Admin|null  $recipient  account that will read it (null = current request language)
     */
    public static function t(string $template, array $replace = [], $recipient = null): string
    {
        $locale = $recipient ? Locale::forAccount($recipient) : app()->getLocale();

        return __($template, $replace, $locale);
    }
}

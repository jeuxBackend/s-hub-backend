<?php

/*
|--------------------------------------------------------------------------
| Supported API languages
|--------------------------------------------------------------------------
| Code => [English name, native name, right-to-left]. The code is what the
| apps send as `locale` (or in Accept-Language) and what is saved per user.
| English is the default and the fallback: a missing translation is shown in
| English, never as an error.
*/

return [
    'default' => 'en',

    'supported' => [
        'en' => ['name' => 'English',    'native_name' => 'English',   'rtl' => false],
        'fr' => ['name' => 'French',     'native_name' => 'Français',  'rtl' => false],
        'pt' => ['name' => 'Portuguese', 'native_name' => 'Português', 'rtl' => false],
        'es' => ['name' => 'Spanish',    'native_name' => 'Español',   'rtl' => false],
        'sw' => ['name' => 'Swahili',    'native_name' => 'Kiswahili', 'rtl' => false],
        'el' => ['name' => 'Greek',      'native_name' => 'Ελληνικά',  'rtl' => false],
        'ar' => ['name' => 'Arabic',     'native_name' => 'العربية',   'rtl' => true],
    ],
];

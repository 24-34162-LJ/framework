<?php

/*
 * FILE PURPOSE
 * File   : app/Support/JsTranslations.php
 * Feature: Language
 * Purpose: Gives the browser scripts the translations they need: only the texts listed in
 *          resources/i18n/js-keys.json (the texts the scripts pass to t()), in the current language.
 */

namespace App\Support;

class JsTranslations
{
    /** @return array<string, string> English text => translated text; empty for English. */
    public static function forLocale(string $locale): array
    {
        $file = lang_path($locale.'.json');
        if ($locale === 'en' || ! is_file($file)) {
            return [];
        }
        $all = json_decode(file_get_contents($file), true) ?: [];
        $keys = json_decode(file_get_contents(resource_path('i18n/js-keys.json')), true) ?: [];

        return array_intersect_key($all, array_flip($keys));
    }
}

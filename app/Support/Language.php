<?php

/*
 * FILE PURPOSE
 * File   : app/Support/Language.php
 * Feature: Language
 * Purpose: The interface languages a user can choose. Translations live in lang/<code>.json;
 *          text with no translation stays in English.
 */

namespace App\Support;

class Language
{
    /** code => name shown in the picker (each in its own language) */
    public const LANGUAGES = [
        'en' => 'English',
        'tl' => 'Tagalog',
        'ja' => '日本語',
        'zh_CN' => '简体中文',
        'ko' => '한국어',
    ];

    public static function valid(?string $code): bool
    {
        return $code !== null && isset(self::LANGUAGES[$code]);
    }
}

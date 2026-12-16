<?php

/*
 * FILE PURPOSE
 * File   : app/Support/PlateNumber.php
 * Feature: Driver role / delivery
 * Purpose: Philippine LTO plate numbers for four-wheel vehicles (trucks):
 *            - current series (2014 onward): 3 letters + 4 digits, e.g. "NBC 1234"
 *            - older series (still on the road): 3 letters + 3 digits, e.g. "ABC 123"
 *          Typed plates are cleaned (case, spaces, dashes) and saved in one form: "ABC 1234".
 *          The JavaScript check in public/assets/js/plate_number.js follows the same rule.
 */

namespace App\Support;

final class PlateNumber
{
    /** The saved form: 3 letters, one space, 3 or 4 digits. */
    public const PATTERN = '/^[A-Z]{3} \d{3,4}$/';

    public const EXAMPLE = 'ABC 1234';

    /** "abc-1234", " Abc1234 " → "ABC 1234"; null when it is not an LTO plate. */
    public static function normalize(?string $value): ?string
    {
        $compact = strtoupper((string) preg_replace('/[\s\-.]+/u', '', (string) $value));
        if (! preg_match('/^([A-Z]{3})(\d{3,4})$/', $compact, $m)) {
            return null;
        }
        // An all-zero number is never issued.
        if ((int) $m[2] === 0) {
            return null;
        }

        return $m[1].' '.$m[2];
    }

    public static function isValid(?string $value): bool
    {
        return self::normalize($value) !== null;
    }
}

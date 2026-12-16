<?php

/*
 * FILE PURPOSE
 * File   : app/Support/PhoneNumber.php
 * Feature: Notifications
 * Purpose: Cleans and checks Philippine mobile numbers (09..., +639..., 639...) for SMS.
 */

namespace App\Support;

/**
 * Philippine mobile numbers for SMS.
 * Accepts 09XXXXXXXXX, +639XXXXXXXXX or 639XXXXXXXXX (spaces, dashes, dots and parentheses ignored)
 * and stores them as 639XXXXXXXXX. Landlines and anything else are "not a mobile".
 */
class PhoneNumber
{
    public static function normalize(?string $raw): ?string
    {
        $digits = preg_replace('/[\s\-\.\(\)]/', '', (string) $raw);

        if (! preg_match('/^(?:\+?63|0)(9\d{9})$/', (string) $digits, $match)) {
            return null;
        }

        return '63'.$match[1];
    }

    public static function isMobile(?string $raw): bool
    {
        return self::normalize($raw) !== null;
    }

    /**
     * Any country's number, for storing. Philippine mobiles become 639XXXXXXXXX as before;
     * other numbers must be in international form (+<country code><number>, 8 to 15 digits)
     * and are stored as digits with the country code. Returns null when it is not a phone number.
     * Only Philippine mobiles get SMS (the SMS provider sends within the Philippines).
     */
    public static function normalizeInternational(?string $raw): ?string
    {
        if ($ph = self::normalize($raw)) {
            return $ph;
        }

        $digits = preg_replace('/[\s\-\.\(\)]/', '', (string) $raw);

        return preg_match('/^\+([1-9]\d{7,14})$/', (string) $digits, $match) ? $match[1] : null;
    }

    public static function isValid(?string $raw): bool
    {
        return self::normalizeInternational($raw) !== null;
    }

    /** "639171234567" → "+63 917 123 4567"; other numbers get a "+" and are left as they are. */
    public static function display(?string $stored): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $stored);
        if ($digits === '') {
            return null;
        }
        if (preg_match('/^63(\d{3})(\d{3})(\d{4})$/', $digits, $m)) {
            return '+63 '.$m[1].' '.$m[2].' '.$m[3];
        }

        return '+'.$digits;
    }
}

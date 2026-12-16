<?php

/*
 * FILE PURPOSE
 * File   : app/Support/Money.php
 * Feature: Display currency
 * Purpose: Shows a peso amount in the signed-in user's display currency.
 *          Amounts are always stored in PHP; this only changes what is shown.
 *          In Blade: @money($amount) prints it (with the peso figure on hover);
 *          {{ \App\Support\Money::text($amount) }} gives plain text for attributes and messages.
 */

namespace App\Support;

use App\Services\ExchangeRates;
use Illuminate\Support\Facades\Auth;

class Money
{
    private const SYMBOLS = [
        'PHP' => '₱', 'USD' => '$', 'EUR' => '€', 'JPY' => '¥', 'SGD' => 'S$',
        'CNY' => 'CN¥', 'KRW' => '₩', 'AUD' => 'A$', 'GBP' => '£', 'HKD' => 'HK$',
        'CAD' => 'C$', 'NZD' => 'NZ$', 'INR' => '₹', 'IDR' => 'Rp', 'MYR' => 'RM', 'THB' => '฿',
        'ILS' => '₪', 'TRY' => '₺', 'MXN' => 'MX$', 'BRL' => 'R$', 'PLN' => 'zł', 'ZAR' => 'R',
        // CHF, SEK, NOK, DKK, CZK, HUF, RON and ISK show their code: "CHF 1,234.00"
    ];

    /** Currencies shown without decimals */
    private const NO_DECIMALS = ['JPY', 'KRW', 'IDR', 'HUF', 'ISK'];

    /** The currency in use: the user's choice when a rate exists for it, otherwise PHP */
    public static function currency(): string
    {
        $chosen = strtoupper((string) (Auth::user()?->display_currency ?? 'PHP'));
        if (! array_key_exists($chosen, ExchangeRates::CURRENCIES)) {
            return 'PHP';
        }

        return app(ExchangeRates::class)->rate($chosen) === null ? 'PHP' : $chosen;
    }

    public static function peso(float|int|string|null $amount): string
    {
        return self::format((float) $amount, 'PHP');
    }

    /** Plain text in the display currency, e.g. "$837.62" */
    public static function text(float|int|string|null $amount): string
    {
        $currency = self::currency();
        $rate = app(ExchangeRates::class)->rate($currency) ?? 1.0;

        return self::format((float) $amount * $rate, $currency);
    }

    /** HTML for Blade: the converted amount, with the original peso amount as a tooltip */
    public static function html(float|int|string|null $amount): string
    {
        $text = e(self::text($amount));
        if (self::currency() === 'PHP') {
            return $text;
        }

        return '<span class="money-fx" title="'.e(self::peso($amount)).'">'.$text.'</span>';
    }

    public static function symbol(?string $currency = null): string
    {
        return self::SYMBOLS[$currency ?? self::currency()] ?? '';
    }

    public static function format(float $amount, string $currency): string
    {
        $decimals = in_array($currency, self::NO_DECIMALS, true) ? 0 : 2;
        $sign = $amount < 0 ? '-' : '';

        return $sign.(self::SYMBOLS[$currency] ?? $currency.' ').number_format(abs($amount), $decimals);
    }
}

<?php

/*
 * FILE PURPOSE
 * File   : app/Services/ExchangeRates.php
 * Feature: Display currency
 * Purpose: Peso exchange rates from the European Central Bank (via the free Frankfurter API),
 *          cached for 6 hours. If the API is down the last good rates are used; with none, null.
 */

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class ExchangeRates
{
    /** Currencies users can pick. ECB publishes all of these against the peso. */
    public const CURRENCIES = [
        'PHP' => 'Philippine Peso',
        'USD' => 'US Dollar',
        'EUR' => 'Euro',
        'JPY' => 'Japanese Yen',
        'SGD' => 'Singapore Dollar',
        'CNY' => 'Chinese Yuan',
        'KRW' => 'South Korean Won',
        'AUD' => 'Australian Dollar',
        'GBP' => 'British Pound',
        'HKD' => 'Hong Kong Dollar',
        'CAD' => 'Canadian Dollar',
        'NZD' => 'New Zealand Dollar',
        'INR' => 'Indian Rupee',
        'IDR' => 'Indonesian Rupiah',
        'MYR' => 'Malaysian Ringgit',
        'THB' => 'Thai Baht',
        'ILS' => 'Israeli New Shekel',
        'TRY' => 'Turkish Lira',
        'CHF' => 'Swiss Franc',
        'SEK' => 'Swedish Krona',
        'NOK' => 'Norwegian Krone',
        'DKK' => 'Danish Krone',
        'PLN' => 'Polish Zloty',
        'CZK' => 'Czech Koruna',
        'HUF' => 'Hungarian Forint',
        'RON' => 'Romanian Leu',
        'ISK' => 'Icelandic Krona',
        'MXN' => 'Mexican Peso',
        'BRL' => 'Brazilian Real',
        'ZAR' => 'South African Rand',
    ];

    private const URL = 'https://api.frankfurter.dev/v1/latest';

    private const FRESH_KEY = 'fx:php:fresh';

    private const LAST_KEY = 'fx:php:last';

    private ?array $memo = null;

    /** ['date' => 'Y-m-d', 'rates' => ['USD' => 0.0156, ...]] (1 PHP = rate units), or null when never fetched */
    public function table(): ?array
    {
        if ($this->memo !== null) {
            return $this->memo ?: null;
        }

        $table = Cache::get(self::FRESH_KEY);
        if ($table === null) {
            $table = $this->fetch();
            if ($table !== null) {
                Cache::put(self::FRESH_KEY, $table, now()->addHours(6));
                Cache::forever(self::LAST_KEY, $table);
            } else {
                // Down: use the last good rates, and wait 10 minutes before asking again
                $table = Cache::get(self::LAST_KEY);
                Cache::put(self::FRESH_KEY, $table ?? [], now()->addMinutes(10));
            }
        }

        $this->memo = $table ?: [];

        return $table ?: null;
    }

    /** Units of $currency for 1 peso, or null when there is no rate */
    public function rate(string $currency): ?float
    {
        if ($currency === 'PHP') {
            return 1.0;
        }
        $rate = $this->table()['rates'][$currency] ?? null;

        return is_numeric($rate) && $rate > 0 ? (float) $rate : null;
    }

    public function date(): ?string
    {
        return $this->table()['date'] ?? null;
    }

    private function fetch(): ?array
    {
        try {
            $response = Http::timeout(5)->acceptJson()->get(self::URL, [
                'base' => 'PHP',
                'symbols' => implode(',', array_diff(array_keys(self::CURRENCIES), ['PHP'])),
            ]);
            $rates = $response->successful() ? $response->json('rates') : null;
            if (! is_array($rates) || $rates === []) {
                return null;
            }

            return ['date' => (string) $response->json('date'), 'rates' => array_map('floatval', $rates)];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}

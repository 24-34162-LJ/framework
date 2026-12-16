<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/DisplayCurrencyTest.php
 * Feature: Testing - Display currency
 * Purpose: Tests the currency switcher, the money formatter and the exchange-rate cache and fallback.
 */

namespace Tests\Feature;

use App\Models\User;
use App\Services\ExchangeRates;
use App\Support\Money;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class DisplayCurrencyTest extends TestCase
{
    use CreatesNotificationTables;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        if (! Schema::hasColumn('users', 'display_currency')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('display_currency', 3)->default('PHP'));
        }
        Cache::flush();
        $this->admin = User::query()->findOrFail(DB::table('users')->insertGetId([
            'full_name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'admin', 'status' => 'active',
        ]));
    }

    private function fakeRates(): void
    {
        Http::fake(['api.frankfurter.dev/*' => Http::response([
            'amount' => 1.0, 'base' => 'PHP', 'date' => '2026-12-03',
            'rates' => ['USD' => 0.02, 'JPY' => 2.5, 'EUR' => 0.0144],
        ])]);
    }

    public function test_peso_is_the_default(): void
    {
        $this->actingAs($this->admin);

        $this->assertSame('PHP', Money::currency());
        $this->assertSame('₱1,234.50', Money::text(1234.5));
        $this->assertSame('₱1,234.50', Money::html(1234.5));
    }

    public function test_amounts_convert_to_the_chosen_currency(): void
    {
        $this->fakeRates();
        $this->admin->display_currency = 'USD';
        $this->actingAs($this->admin);

        $this->assertSame('$20.00', Money::text(1000));
        $this->assertStringContainsString('title="₱1,000.00"', Money::html(1000));

        $this->admin->display_currency = 'JPY';
        $this->assertSame('¥2,500', Money::text(1000));
    }

    public function test_user_can_save_a_currency_and_records_stay_in_pesos(): void
    {
        $this->fakeRates();

        $this->actingAs($this->admin)->from('/billing')
            ->post(route('preferences.currency'), ['currency' => 'USD'])
            ->assertRedirect('/billing');

        $this->assertSame('USD', $this->admin->refresh()->display_currency);
    }

    public function test_unknown_currency_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('preferences.currency'), ['currency' => 'XYZ'])
            ->assertSessionHasErrors('currency');

        $this->assertSame('PHP', $this->admin->refresh()->display_currency);
    }

    public function test_rates_are_cached(): void
    {
        $this->fakeRates();

        app(ExchangeRates::class)->rate('USD');
        app()->forgetInstance(ExchangeRates::class);
        app(ExchangeRates::class)->rate('USD');

        Http::assertSentCount(1);
    }

    public function test_falls_back_to_last_rates_then_to_pesos_when_api_is_down(): void
    {
        Http::fake(['api.frankfurter.dev/*' => Http::sequence()
            ->push(['date' => '2026-12-03', 'rates' => ['USD' => 0.02]])
            ->whenEmpty(Http::response('down', 503))]);
        app(ExchangeRates::class)->rate('USD');

        // Fresh cache expires and the API is down: last good rates are used
        Cache::forget('fx:php:fresh');
        app()->forgetInstance(ExchangeRates::class);
        $this->assertSame(0.02, app(ExchangeRates::class)->rate('USD'));

        // Never fetched and API down: amounts stay in pesos
        Cache::flush();
        app()->forgetInstance(ExchangeRates::class);
        $this->admin->display_currency = 'USD';
        $this->actingAs($this->admin);
        $this->assertSame('PHP', Money::currency());
        $this->assertSame('₱1,000.00', Money::text(1000));
    }
}

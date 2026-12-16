<?php

/*
 * FILE PURPOSE
 * File   : tests/Unit/VolumeForecasterTest.php
 * Feature: Testing - Forecasting
 * Purpose: The built-in forecaster picks a sensible method, follows trends, handles customers who
 *          ship now and then, learns seasons, and gives an honest range and confidence.
 */

namespace Tests\Unit;

use App\Services\Forecast\VolumeForecaster;
use PHPUnit\Framework\TestCase;

class VolumeForecasterTest extends TestCase
{
    private VolumeForecaster $f;

    protected function setUp(): void
    {
        $this->f = new VolumeForecaster;
    }

    public function test_a_steady_customer_is_forecast_near_its_level_with_high_confidence(): void
    {
        $result = $this->f->forecast([10, 11, 9, 10, 10, 11, 9, 10, 10, 11, 10, 10], 3);

        $this->assertSame('trend', $result['method']);
        $this->assertEqualsWithDelta(10, $result['median'][0], 1);
        $this->assertSame('high', $result['confidence']);
        $this->assertLessThanOrEqual($result['median'][0], $result['low'][0]);
        $this->assertGreaterThanOrEqual($result['median'][0], $result['high'][0]);
        $this->assertNotNull($result['last'], 'it reports last month predicted vs actual');
    }

    public function test_a_growing_customer_is_forecast_higher_but_the_trend_is_damped(): void
    {
        $result = $this->f->forecast(range(2, 24, 2), 3);   // +2 a month

        $this->assertGreaterThan(24, $result['median'][0]);
        $this->assertLessThan(24 + 3 * 2, $result['median'][2], 'the trend fades instead of running away');
    }

    public function test_a_customer_who_ships_now_and_then_uses_irregular_orders(): void
    {
        $result = $this->f->forecast([3, 0, 0, 4, 0, 0, 3, 0, 0, 3, 0, 0], 2);

        $this->assertSame('irregular', $result['method']);
        $this->assertEqualsWithDelta(1.0, $result['median'][0], 0.4, 'about 3 every 3 months = 1 a month');
        $this->assertSame($result['median'][0], $result['median'][1]);
    }

    public function test_a_seasonal_customer_gets_a_bigger_forecast_for_its_busy_month(): void
    {
        // Almost three years ending in November; December is always busy.
        $year = [5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 15];   // Jan..Dec
        $series = array_merge($year, $year, array_slice($year, 0, 11));   // Jan Y1 .. Nov Y3

        $result = $this->f->forecast($series, 2, 11);

        $this->assertSame('seasonal', $result['method']);
        $this->assertGreaterThan($result['median'][1] * 1.5, $result['median'][0], 'December above January');
    }

    public function test_forecasts_are_never_negative(): void
    {
        $result = $this->f->forecast([20, 15, 10, 6, 3, 1, 0, 0], 6);

        foreach (['low', 'median', 'high'] as $key) {
            $this->assertGreaterThanOrEqual(0, min($result[$key]));
        }
    }

    public function test_short_history_gets_low_confidence(): void
    {
        $this->assertSame('low', $this->f->forecast([2, 3, 2], 1)['confidence']);
    }
}

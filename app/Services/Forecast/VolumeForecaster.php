<?php

/*
 * FILE PURPOSE
 * File   : app/Services/Forecast/VolumeForecaster.php
 * Feature: Forecasting
 * Purpose: Built-in monthly volume forecaster (plain PHP, no API, runs on shared hosting).
 *          Picks a method per customer:
 *            - "trend"     Holt's damped trend smoothing, for customers who ship most months.
 *            - "seasonal"  the same on season-adjusted data, for 24+ months with a clear yearly pattern.
 *            - "irregular" Croston (SBA) for customers who ship now and then: how often x how much.
 *          The likely range comes from the method's own past mistakes: it replays recent months
 *          as if forecasting then (a backtest) and uses those errors for the band and the accuracy.
 */

namespace App\Services\Forecast;

class VolumeForecaster
{
    public const METHODS = [
        'trend' => 'Trend',
        'seasonal' => 'Seasonal',
        'irregular' => 'Irregular orders',
    ];

    private const BACKTEST_MONTHS = 6;

    /**
     * @param  list<int|float>  $series  monthly counts from the first month the customer shipped
     * @param  int  $lastMonthNo  calendar month (1-12) of the last value, for seasonality
     * @return array{method: string, low: list<float>, median: list<float>, high: list<float>,
     *               confidence: string, accuracy: ?float, last: ?array{predicted: float, actual: float}}
     */
    public function forecast(array $series, int $horizon, int $lastMonthNo = 12): array
    {
        $series = array_values(array_map('floatval', $series));
        $method = $this->chooseMethod($series);
        $median = array_map(fn ($v) => max(0.0, $v), $this->predict($method, $series, $horizon, $lastMonthNo));

        // Backtest: forecast each of the last few months from the months before it.
        $errors = [];
        $last = null;
        $tests = min(self::BACKTEST_MONTHS, count($series) - 3);
        for ($i = count($series) - $tests; $i < count($series); $i++) {
            if ($i < 3) {
                continue;
            }
            $past = array_slice($series, 0, $i);
            $monthNo = (($lastMonthNo - (count($series) - $i) - 1) % 12 + 12) % 12 + 1;   // month of $past's last value
            $predicted = max(0.0, $this->predict($this->chooseMethod($past), $past, 1, $monthNo)[0]);
            $errors[] = $series[$i] - $predicted;
            $last = ['predicted' => round($predicted, 1), 'actual' => $series[$i]];
        }

        [$low, $high] = $this->band($median, $errors);
        $actualSum = array_sum(array_slice($series, -count($errors)));
        $wape = $errors && $actualSum > 0 ? array_sum(array_map('abs', $errors)) / $actualSum : null;

        return [
            'method' => $method,
            'low' => $low,
            'median' => $median,
            'high' => $high,
            'confidence' => count($errors) < 3 || $wape === null ? 'low' : ($wape <= 0.25 ? 'high' : ($wape <= 0.5 ? 'medium' : 'low')),
            // % accurate on past months; not shown for irregular orders, where single months are hit or miss.
            'accuracy' => $wape === null || $method === 'irregular' ? null : max(0, (int) round(100 * (1 - $wape))),
            'last' => $last,
        ];
    }

    public function chooseMethod(array $series): string
    {
        $n = count($series);
        $active = count(array_filter($series, fn ($v) => $v > 0));
        if ($n > 0 && $active / $n < 0.5) {
            return 'irregular';
        }
        if ($n >= 24 && $this->seasonalStrength($series) >= 0.15) {
            return 'seasonal';
        }

        return 'trend';
    }

    /** @return list<float> */
    private function predict(string $method, array $series, int $horizon, int $lastMonthNo): array
    {
        return match ($method) {
            'irregular' => $this->croston($series, $horizon),
            'seasonal' => $this->seasonal($series, $horizon, $lastMonthNo),
            default => $this->holt($series, $horizon),
        };
    }

    /**
     * Holt's linear trend with damping (the trend fades so it never runs away).
     * The smoothing weights are picked by trying a small grid and keeping the best one-step fit.
     *
     * @return list<float>
     */
    public function holt(array $series, int $horizon): array
    {
        $n = count($series);
        if ($n === 0) {
            return array_fill(0, $horizon, 0.0);
        }
        if ($n < 3) {
            return array_fill(0, $horizon, array_sum($series) / $n);
        }

        $best = null;
        foreach ([0.2, 0.4, 0.6, 0.8] as $alpha) {
            foreach ([0.0, 0.1, 0.2] as $beta) {
                [$level, $trend, $sse] = $this->holtFit($series, $alpha, $beta, 0.9);
                if ($best === null || $sse < $best[2]) {
                    $best = [$level, $trend, $sse];
                }
            }
        }
        [$level, $trend] = $best;

        $out = [];
        $damp = 0.0;
        for ($h = 1; $h <= $horizon; $h++) {
            $damp += 0.9 ** $h;
            $out[] = $level + $damp * $trend;
        }

        return $out;
    }

    /** @return array{0: float, 1: float, 2: float} level, trend, sum of squared one-step errors */
    private function holtFit(array $series, float $alpha, float $beta, float $phi): array
    {
        $level = $series[0];
        $trend = $series[1] - $series[0];
        $sse = 0.0;
        for ($t = 1, $n = count($series); $t < $n; $t++) {
            $guess = $level + $phi * $trend;
            $sse += ($series[$t] - $guess) ** 2;
            $prev = $level;
            $level = $alpha * $series[$t] + (1 - $alpha) * $guess;
            $trend = $beta * ($level - $prev) + (1 - $beta) * $phi * $trend;
        }

        return [$level, $trend, $sse];
    }

    /**
     * Croston's method, SBA version: forecasts the average size of an order and the average gap
     * between orders, and gives size / gap per month. Flat over the horizon.
     *
     * @return list<float>
     */
    public function croston(array $series, int $horizon, float $alpha = 0.2): array
    {
        $size = null;
        $gap = null;
        $sinceLast = 0;
        $seenOrder = false;
        foreach ($series as $v) {
            $sinceLast++;
            if ($v <= 0) {
                continue;
            }
            $size = $size === null ? $v : $alpha * $v + (1 - $alpha) * $size;
            // The gap between orders is only known from the second order on.
            if ($seenOrder) {
                $gap = $gap === null ? $sinceLast : $alpha * $sinceLast + (1 - $alpha) * $gap;
            }
            $seenOrder = true;
            $sinceLast = 0;
        }
        $gap ??= max(count($series), 1);   // one order so far: once in the whole history
        $rate = $size === null ? 0.0 : (1 - $alpha / 2) * $size / max($gap, 1);

        return array_fill(0, $horizon, $rate);
    }

    /**
     * Season-adjusted trend: divide each month by its month-of-year index, forecast the trend,
     * then multiply the index back in.
     *
     * @return list<float>
     */
    private function seasonal(array $series, int $horizon, int $lastMonthNo): array
    {
        $index = $this->seasonalIndex($series, $lastMonthNo);
        $n = count($series);
        $adjusted = [];
        foreach ($series as $i => $v) {
            $adjusted[] = $v / $index[$this->monthOf($i, $n, $lastMonthNo)];
        }

        $out = [];
        foreach ($this->holt($adjusted, $horizon) as $h => $v) {
            $out[] = $v * $index[(($lastMonthNo + $h) % 12) + 1];
        }

        return $out;
    }

    /** @return array<int, float> month number (1-12) => index around 1.0, shrunk halfway to 1 for safety */
    private function seasonalIndex(array $series, int $lastMonthNo): array
    {
        $n = count($series);
        $mean = array_sum($series) / max($n, 1);
        $sums = array_fill(1, 12, 0.0);
        $counts = array_fill(1, 12, 0);
        foreach ($series as $i => $v) {
            $m = $this->monthOf($i, $n, $lastMonthNo);
            $sums[$m] += $v;
            $counts[$m]++;
        }
        $index = [];
        for ($m = 1; $m <= 12; $m++) {
            $raw = $mean > 0 && $counts[$m] ? ($sums[$m] / $counts[$m]) / $mean : 1.0;
            $index[$m] = max(0.2, 1 + 0.5 * ($raw - 1));
        }

        return $index;
    }

    /** How far the month-of-year averages swing from the overall mean (0 = no season). */
    private function seasonalStrength(array $series): float
    {
        $index = $this->seasonalIndex($series, 12);

        return (max($index) - min($index)) / 2;
    }

    private function monthOf(int $i, int $n, int $lastMonthNo): int
    {
        return ((($lastMonthNo - 1 - ($n - 1 - $i)) % 12) + 12) % 12 + 1;
    }

    /**
     * 80% range (10th to 90th percentile) from the backtest errors, widening with each month ahead.
     * Without enough history it falls back to a count-based spread (about ±1.3 x sqrt of the volume).
     *
     * @return array{0: list<float>, 1: list<float>}
     */
    private function band(array $median, array $errors): array
    {
        $low = [];
        $high = [];
        sort($errors);
        foreach ($median as $h => $m) {
            $widen = sqrt($h + 1);
            if (count($errors) >= 3) {
                $down = min(0.0, $this->percentile($errors, 0.1)) * $widen;
                $up = max(0.0, $this->percentile($errors, 0.9)) * $widen;
                // Never narrower than plain counting noise.
                $noise = 1.28 * sqrt(max($m, 0.25)) * 0.5;
                $down = min($down, -$noise);
                $up = max($up, $noise);
            } else {
                $down = -1.28 * sqrt(max($m, 0.5)) * $widen;
                $up = -$down;
            }
            $low[] = max(0.0, $m + $down);
            $high[] = max($m, $m + $up);
        }

        return [$low, $high];
    }

    private function percentile(array $sorted, float $p): float
    {
        $pos = ($count = count($sorted)) > 1 ? $p * ($count - 1) : 0;
        $lo = (int) floor($pos);
        $hi = min($lo + 1, $count - 1);

        return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($pos - $lo);
    }
}

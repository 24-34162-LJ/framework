<?php

/*
 * FILE PURPOSE
 * File   : app/Services/Forecast/MlForecast.php
 * Feature: Forecasting
 * Purpose: Stores and reads the machine learning model's forecast (made by ml/predict.py through
 *          `php artisan forecast:ml`). The Forecasting page and dashboard card show it. When no
 *          forecast is saved for the current month, they ask for `php artisan forecast:ml` to be run.
 */

namespace App\Services\Forecast;

class MlForecast
{
    /** @param  string|null  $file  where the forecast is kept (tests use a temporary file) */
    public function __construct(private ?string $file = null)
    {
    }

    private function path(): string
    {
        return $this->file ?? storage_path('app/ml_forecast.json');
    }

    public function save(array $result): void
    {
        $result['generated_at'] = now()->toIso8601String();
        file_put_contents($this->path(), json_encode($result, JSON_PRETTY_PRINT));
    }

    /**
     * The saved forecast, only if it is for $month (Y-m). An older file is ignored, so the page
     * never shows a forecast made for a month that has already passed.
     *
     * @return array{target_month: string, model: string, predictions: array<string, float>, test_metrics: array, current_system_test_metrics: array, generated_at: string}|null
     */
    public function forMonth(string $month): ?array
    {
        if (! is_file($this->path())) {
            return null;
        }
        $data = json_decode((string) file_get_contents($this->path()), true);

        return is_array($data) && ($data['target_month'] ?? null) === $month && isset($data['predictions']) ? $data : null;
    }
}

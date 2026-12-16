<?php

/*
 * FILE PURPOSE
 * File   : app/Console/Commands/ForecastWithModel.php
 * Feature: Forecasting
 * Purpose: Runs the trained machine learning model (ml/predict.py) on every client's monthly
 *          shipment history and saves next month's predictions for the Forecasting page.
 *          Usage: php artisan forecast:ml
 *          Python comes from ML_PYTHON in .env (default "python").
 */

namespace App\Console\Commands;

use App\Services\Forecast\MlForecast;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

class ForecastWithModel extends Command
{
    protected $signature = 'forecast:ml';

    protected $description = 'Predict next month\'s shipments per client with the trained machine learning model';

    public function handle(MlForecast $store): int
    {
        // The month being forecast is the current one: history stops at the last full month,
        // the same as the built-in forecast on the Forecasting page.
        $target = CarbonImmutable::now()->startOfMonth();
        $payload = ['target_month' => $target->format('Y-m'), 'clients' => (object) $this->history($target)];

        $script = base_path('ml/predict.py');
        $result = Process::path(base_path('ml'))
            ->timeout(120)
            ->input(json_encode($payload))
            ->run([config('services.ml.python', 'python'), $script]);

        if ($result->failed()) {
            $this->error('The model could not run: '.trim($result->errorOutput()));

            return self::FAILURE;
        }
        $output = json_decode($result->output(), true);
        if (! is_array($output) || ! isset($output['predictions'])) {
            $this->error('The model returned no predictions.');

            return self::FAILURE;
        }

        $store->save($output);
        $this->info(sprintf('Saved %s forecast for %d client(s), about %d shipments in total (model: %s).',
            $target->format('M Y'), count($output['predictions']), round(array_sum($output['predictions'])), $output['model']));

        return self::SUCCESS;
    }

    /**
     * Shipments, imports, sea shipments and containers per client per month, from each client's
     * first shipment up to the last full month. Cancelled and archived shipments are left out,
     * the same rule as the built-in forecast. Months with no shipments are 0.
     */
    private function history(CarbonImmutable $end): array
    {
        $containers = DB::table('containers')->selectRaw('shipment_id, COUNT(*) AS n')->groupBy('shipment_id');

        $rows = DB::table('shipments as s')
            ->leftJoinSub($containers, 'c', 'c.shipment_id', '=', 's.shipment_id')
            ->whereNull('s.archived_at')
            ->whereRaw("LOWER(TRIM(COALESCE(s.current_status, ''))) <> 'cancelled'")
            ->whereNotNull('s.client_id')
            ->where('s.created_at', '<', $end)
            ->selectRaw("s.client_id, SUBSTR(s.created_at, 1, 7) AS month, COUNT(*) AS shipments,
                SUM(CASE WHEN LOWER(s.transaction_type) = 'import' THEN 1 ELSE 0 END) AS imports,
                SUM(CASE WHEN LOWER(s.mode) = 'sea' THEN 1 ELSE 0 END) AS sea,
                COALESCE(SUM(c.n), 0) AS containers")
            ->groupBy('s.client_id', 'month')
            ->get();

        $byClient = [];
        foreach ($rows as $r) {
            $byClient[$r->client_id][$r->month] = $r;
        }

        $last = $end->subMonth()->format('Y-m');
        $clients = [];
        foreach ($byClient as $id => $months) {
            $series = ['months' => [], 'shipments' => [], 'imports' => [], 'sea' => [], 'containers' => []];
            for ($m = CarbonImmutable::createFromFormat('!Y-m', min(array_keys($months))); $m->format('Y-m') <= $last; $m = $m->addMonth()) {
                $r = $months[$m->format('Y-m')] ?? null;
                $series['months'][] = $m->format('Y-m');
                foreach (['shipments', 'imports', 'sea', 'containers'] as $key) {
                    $series[$key][] = (int) ($r->{$key} ?? 0);
                }
            }
            $clients[(string) $id] = $series;
        }

        return $clients;
    }
}

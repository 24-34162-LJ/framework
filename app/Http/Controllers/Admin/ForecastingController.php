<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Admin/ForecastingController.php
 * Feature: Forecasting
 * Purpose: Customer volume forecasting with the trained machine learning model (BAT 402 project):
 *          counts each client's shipments per month and shows the model's prediction for next month.
 *          The predictions come from ml/predict.py, saved by `php artisan forecast:ml`
 *          (start-app.bat runs it at startup). No outside service or API is used.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Forecast\MlForecast;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer Volume Forecasting (machine learning)
 * ----------------------------------------------
 *   Step 1  buildHistory()   Shipments per client per month (cancelled and archived left out),
 *                            this month so far, and containers per shipment.
 *   Step 2  mlForecast()     The model's saved prediction for next month (ml/predict.py).
 *   Step 3  summarize()      Next month per client vs. the last 3 months, a company total,
 *                            containers / truck trips and the biggest movers.
 *   Step 4  index()          Reports -> Forecasting tab (chart + table); export() gives a CSV.
 *
 * Page: /admin/reports/forecasting
 */
class ForecastingController extends Controller
{
    private const HISTORY_MONTHS = 24;   // how far back the chart and averages look
    private const MIN_MONTHS = 3;        // months since the first shipment before a client is listed
    private const MIN_SHIPMENTS = 6;     // shipments needed in that time before a client is listed
    private const MIN_TREND_VOLUME = 1;  // shipments a month needed before we show a trend
    private const TREND_THRESHOLD = 10;  // % change counted as "up" or "down"

    public function __construct(private MlForecast $ml)
    {
    }

    public function index(Request $request): View
    {
        $data = $this->forecast();

        // 0 = all customers together (the company total).
        $clientId = $request->integer('client_id');
        $listed = array_column($data['rows'], 'name', 'id');
        $selected = $clientId && isset($listed[$clientId]) ? $clientId : 0;

        return view('admin.forecasting.index', [
            'rows' => $data['rows'],
            'skipped' => $data['skipped'],
            'total' => $data['total'],
            'movers' => $data['movers'],
            'selected' => $selected,
            'clients' => $listed,
            'chart' => $this->chart($data, $selected),
            'nextMonth' => $data['nextMonth'],
            'monthNow' => $data['monthNow'],
            'ml' => $data['ml'],
        ]);
    }

    /** CSV of the forecast table, for the owner. */
    public function export(): StreamedResponse
    {
        $data = $this->forecast();
        $file = 'volume-forecast-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            $csv = fn (array $row) => fputcsv($out, $row, escape: '\\');
            $csv(['Customer', 'Avg. last 3 months', 'This month so far', 'ML forecast '.$data['nextMonth'], 'Trend %']);
            if ($t = $data['total']) {
                $csv(['ALL CUSTOMERS', $t['recent_avg'], $t['mtd'], $t['next'], $t['change']]);
            }
            foreach ($data['rows'] as $r) {
                $csv([$r['name'], $r['recent_avg'], $r['mtd'], $r['next'], $r['change']]);
            }
            foreach ($data['skipped'] as $s) {
                $csv([$s['name'], 'Not enough data yet ('.$s['shipments'].' of '.self::MIN_SHIPMENTS.' shipments)']);
            }
            if (! $data['ml']) {
                $csv(['No machine learning forecast yet for '.$data['nextMonth'].': run php artisan forecast:ml']);
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Short version for the Admin Dashboard card (same forecast, no chart).
     */
    public function summary(): array
    {
        $data = $this->forecast();

        return array_intersect_key($data, array_flip(['rows', 'skipped', 'nextMonth', 'total', 'movers', 'ml']));
    }

    /**
     * Steps 1-3 together: history -> model forecast -> summary.
     */
    private function forecast(): array
    {
        // Step 1: monthly history per client. The month being forecast is the current one.
        [$months, $history, $names, $monthToDate, $containers] = $this->buildHistory();
        $target = CarbonImmutable::now()->startOfMonth()->format('Y-m');
        $totalHistory = $this->totalHistory($history, count($months));

        // Step 2: the model's prediction for that month (null if forecast:ml has not run yet).
        $ml = $this->mlForecast($target);

        // Only clients with enough history are listed; every client still counts in the total.
        $eligible = array_filter($history, fn (array $counts) => $this->monthsSinceFirstShipment($counts) >= self::MIN_MONTHS
            && array_sum($counts) >= self::MIN_SHIPMENTS);
        $skipped = [];
        foreach (array_diff_key($history, $eligible) as $id => $counts) {
            $skipped[] = ['name' => rtrim($names[$id] ?? "Client #$id", '.'), 'shipments' => (int) array_sum($counts)];
        }

        // Step 3: summarize per client and for the whole company.
        $rows = [];
        $total = null;
        if ($ml) {
            $rows = $this->summarize(array_intersect_key($ml['predictions'], $eligible), $history, $names, $monthToDate);
            $total = $this->totalRow($ml['total'], $totalHistory, array_sum($monthToDate), $containers);
        }

        return [
            'rows' => $rows,
            'skipped' => $ml ? $skipped : [],
            'total' => $total,
            'totalHistory' => $totalHistory,
            'movers' => $this->movers($rows),
            'names' => $names,
            'history' => $history,
            'monthToDate' => $monthToDate,
            'months' => $months,
            'ml' => $ml,
            'nextMonth' => $this->monthLabel($target),
            'monthNow' => CarbonImmutable::now()->translatedFormat('M Y'),
        ];
    }

    /**
     * Step 2: the machine learning model's forecast for $month, saved by `php artisan forecast:ml`.
     * Its company total covers every client the model forecast.
     *
     * @return array{predictions: array<int, float>, total: float, model: string, metrics: array, current: array, generated_at: ?string}|null
     */
    private function mlForecast(string $month): ?array
    {
        $saved = $this->ml->forMonth($month);
        if (! $saved) {
            return null;
        }
        $predictions = [];
        foreach ($saved['predictions'] as $id => $value) {
            $predictions[(int) $id] = (float) $value;
        }

        return [
            'predictions' => $predictions,
            'total' => round(array_sum($predictions), 1),
            'model' => $saved['model'],
            'metrics' => $saved['test_metrics'] ?? [],
            'current' => $saved['current_system_test_metrics'] ?? [],
            'generated_at' => $saved['generated_at'] ?? null,
        ];
    }

    /**
     * Step 1: shipments per client per month for the last HISTORY_MONTHS full months.
     * The current month is not finished, so it is kept apart as "this month so far".
     * Cancelled and archived shipments are left out.
     *
     * @return array{0: list<string>, 1: array<int, list<int>>, 2: array<int, string>, 3: array<int, int>, 4: array}
     */
    private function buildHistory(): array
    {
        $end = CarbonImmutable::now()->startOfMonth();
        $start = $end->subMonths(self::HISTORY_MONTHS);
        $months = [];
        for ($m = $start; $m < $end; $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        $base = fn () => DB::table('shipments')
            ->whereNull('archived_at')
            ->whereRaw("LOWER(TRIM(COALESCE(current_status, ''))) <> 'cancelled'")
            ->where('created_at', '>=', $start);

        $counts = $base()->where('created_at', '<', $end)
            ->selectRaw("client_id, SUBSTR(created_at, 1, 7) AS month, COUNT(*) AS volume")
            ->groupBy('client_id', 'month')
            ->get();

        $history = [];
        foreach ($counts as $row) {
            $history[$row->client_id] ??= array_fill_keys($months, 0);   // months with no shipments = 0
            $history[$row->client_id][$row->month] = (int) $row->volume;
        }
        $history = array_map('array_values', $history);

        $monthToDate = $base()->where('created_at', '>=', $end)
            ->selectRaw('client_id, COUNT(*) AS volume')->groupBy('client_id')
            ->pluck('volume', 'client_id')->map(fn ($v) => (int) $v)->all();

        $names = DB::table('clients')->whereIn('client_id', array_keys($history + $monthToDate))->pluck('client_name', 'client_id')->all();

        return [$months, $history, $names, $monthToDate, $this->containerMix($base()->where('created_at', '<', $end))];
    }

    /**
     * Containers per shipment and the 20 ft / 40 ft split, from the same shipments.
     *
     * @return array{per_shipment: float, mix: array<string, float>}
     */
    private function containerMix($shipments): array
    {
        $ids = $shipments->pluck('shipment_id');
        $sizes = DB::table('containers')->whereIn('shipment_id', $ids)
            ->selectRaw("SUBSTR(UPPER(TRIM(COALESCE(size_type, ''))), 1, 2) AS size, COUNT(*) AS n")
            ->groupBy('size')->pluck('n', 'size')->map(fn ($v) => (int) $v)->all();
        $all = array_sum($sizes);
        $mix = [];
        foreach (['20' => '20 ft', '40' => '40 ft', '45' => '45 ft'] as $key => $label) {
            if (! empty($sizes[$key])) {
                $mix[$label] = $sizes[$key] / $all;
            }
        }

        return ['per_shipment' => $ids->count() ? $all / $ids->count() : 0.0, 'mix' => $mix];
    }

    /**
     * Step 3: the model's next-month prediction per client vs. the average of the last 3 months.
     *
     * @param  array<int, float>  $predictions
     */
    private function summarize(array $predictions, array $history, array $names, array $monthToDate): array
    {
        $rows = [];
        foreach ($predictions as $id => $next) {
            $rows[] = ['id' => $id, 'name' => $names[$id] ?? "Client #$id"] + $this->rowValues($next, $history[$id], $monthToDate[$id] ?? 0);
        }
        usort($rows, fn ($a, $b) => [$b['next'], $b['recent_avg'], $a['name']] <=> [$a['next'], $a['recent_avg'], $b['name']]);

        return $rows;
    }

    private function rowValues(float $next, array $history, int $mtd): array
    {
        $recent = array_slice($history, -3);
        $recentAvg = array_sum($recent) / max(count($recent), 1);
        $change = $recentAvg > 0 ? (($next - $recentAvg) / $recentAvg) * 100 : ($next > 0 ? 100 : 0);

        return [
            'recent_avg' => round($recentAvg, 1),
            'mtd' => $mtd,
            'next' => round($next, 1),
            'change' => (int) round($change),
            // Under 1 shipment a month, a percentage is noise (0.3 to 0 would read "Down 94%").
            'trend' => max($recentAvg, $next) < self::MIN_TREND_VOLUME ? 'low' : ($change >= self::TREND_THRESHOLD ? 'up' : ($change <= -self::TREND_THRESHOLD ? 'down' : 'steady')),
        ];
    }

    /** All customers together, with containers and truck trips (one container per truck trip). */
    private function totalRow(float $next, array $history, int $mtd, array $containers): array
    {
        $row = $this->rowValues($next, $history, $mtd);
        $row['containers'] = $containers['per_shipment'] > 0 ? (int) round($next * $containers['per_shipment']) : null;
        $row['mix'] = array_map(fn ($share) => (int) round($share * ($row['containers'] ?? 0)), $containers['mix']);

        return $row;
    }

    /** @return array{up: list<array>, down: list<array>} the three biggest risers and fallers */
    private function movers(array $rows): array
    {
        $up = array_values(array_filter($rows, fn ($r) => $r['trend'] === 'up'));
        $down = array_values(array_filter($rows, fn ($r) => $r['trend'] === 'down'));
        usort($up, fn ($a, $b) => $b['change'] <=> $a['change']);
        usort($down, fn ($a, $b) => $a['change'] <=> $b['change']);

        return ['up' => array_slice($up, 0, 3), 'down' => array_slice($down, 0, 3)];
    }

    /** @return list<int> */
    private function totalHistory(array $history, int $months): array
    {
        $total = array_fill(0, $months, 0);
        foreach ($history as $counts) {
            foreach ($counts as $i => $v) {
                $total[$i] += $v;
            }
        }

        return $total;
    }

    /** Chart for one client (or all customers when $selected is 0), from the first shipment on. */
    private function chart(array $data, int $selected): ?array
    {
        if (! $data['ml']) {
            return null;
        }
        if ($selected) {
            $history = $data['history'][$selected];
            $mtd = $data['monthToDate'][$selected] ?? 0;
            $next = $data['ml']['predictions'][$selected] ?? null;
        } else {
            $history = $data['totalHistory'];
            $mtd = array_sum($data['monthToDate']);
            $next = $data['ml']['total'];
        }

        $skip = count($history) - count($this->trimLeadingZeros($history));
        $months = array_slice($data['months'], $skip);

        return [
            'labels' => array_merge(array_map([$this, 'monthLabel'], $months), [$data['nextMonth']]),
            'actual' => array_values(array_slice($history, $skip)),
            'mtd' => $mtd,
            'ml' => $next === null ? null : round($next, 1),
        ];
    }

    /** Months from the client's first shipment to the end of the history window. */
    private function monthsSinceFirstShipment(array $counts): int
    {
        return count($this->trimLeadingZeros($counts));
    }

    /** Drop the empty months before a client's first shipment (they were not a client yet). */
    private function trimLeadingZeros(array $counts): array
    {
        while ($counts && reset($counts) == 0) {
            array_shift($counts);
        }

        return array_values($counts);
    }

    private function monthLabel(string $month): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month)->translatedFormat('M Y');
    }

}

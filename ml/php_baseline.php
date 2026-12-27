<?php

/*
 * Runs AstraTrack's CURRENT forecaster (App\Services\Forecast\VolumeForecaster) on the same
 * synthetic data and test months as the notebook, so the machine learning model is compared
 * with exactly what the system uses today.
 *
 * For every client and every test month (Jun - Nov 2026) it forecasts one month ahead using
 * only the months before it, same as the notebook does.
 *
 * Run from the ml folder:   php php_baseline.php
 * Output:                   data/php_baseline.csv  (client_id, month, php_forecast, php_method)
 */

require __DIR__.'/../vendor/autoload.php';

use App\Services\Forecast\VolumeForecaster;

const TEST_START = '2026-06';
const TEST_END = '2026-11';

// 1. Count non-cancelled shipments per client per month (same rule as the notebook)
$counts = [];
$fh = fopen(__DIR__.'/data/shipments.csv', 'r');
$header = fgetcsv($fh, escape: '\\');
$col = array_flip($header);
while (($row = fgetcsv($fh, escape: '\\')) !== false) {
    if ($row[$col['current_status']] === 'cancelled') {
        continue;
    }
    $month = substr($row[$col['created_at']], 0, 7);
    $counts[(int) $row[$col['client_id']]][$month] = ($counts[(int) $row[$col['client_id']]][$month] ?? 0) + 1;
}
fclose($fh);

// 2. Full month list, empty months = 0 from each client's first month
$allMonths = [];
foreach ($counts as $months) {
    $allMonths = array_merge($allMonths, array_keys($months));
}
$first = min($allMonths);
$last = max($allMonths);
$months = [];
for ($d = new DateTimeImmutable($first.'-01'); $d->format('Y-m') <= $last; $d = $d->modify('+1 month')) {
    $months[] = $d->format('Y-m');
}

// 3. One-step-ahead forecast for each test month, using only earlier months
$forecaster = new VolumeForecaster();
$out = fopen(__DIR__.'/data/php_baseline.csv', 'w');
fputcsv($out, ['client_id', 'month', 'php_forecast', 'php_method'], escape: '\\');
ksort($counts);
foreach ($counts as $clientId => $byMonth) {
    $start = min(array_keys($byMonth));
    foreach ($months as $i => $target) {
        if ($target < TEST_START || $target > TEST_END || $target <= $start) {
            continue;
        }
        $history = [];
        foreach (array_slice($months, 0, $i) as $m) {
            if ($m >= $start) {
                $history[] = $byMonth[$m] ?? 0;
            }
        }
        $lastMonthNo = (int) substr($months[$i - 1], 5, 2);
        $result = $forecaster->forecast($history, 1, $lastMonthNo);
        fputcsv($out, [$clientId, $target, round($result['median'][0], 4), $result['method']], escape: '\\');
    }
}
fclose($out);
echo "written data/php_baseline.csv\n";

<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Admin/ReportController.php
 * Feature: Admin - Reports
 * Purpose: Admin reports page: counts shipments/billing by date range and exports them as CSV.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const REPORTS = ['overview', 'shipments', 'clients', 'transactions', 'billing', 'activity'];

    public function index(Request $request): View|StreamedResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $today = now()->toDateString();
        $report = (string) $request->query('report', 'overview');
        if (! in_array($report, self::REPORTS, true)) {
            $report = 'overview';
        }
        $from = $this->validDate((string) $request->query('from', now()->startOfMonth()->toDateString())) ?: now()->startOfMonth()->toDateString();
        $to = $this->validDate((string) $request->query('to', $today)) ?: $today;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $clientId = $report === 'activity' ? 0 : $request->integer('client_id');
        $filter = trim((string) $request->query('filter', ''));
        $search = trim((string) $request->query('q', ''));
        $export = $request->query('export') === 'csv';
        $labels = [
            'overview' => 'Reports Overview', 'shipments' => 'Shipment Report', 'clients' => 'Client Report',
            'transactions' => 'Transaction Report', 'billing' => 'Billing & Payments Report', 'activity' => 'Activity Report',
        ];
        $tabs = ['shipments' => 'Shipments', 'clients' => 'Clients', 'transactions' => 'Transactions', 'billing' => 'Billing & Payments', 'activity' => 'Activity'];
        $clients = DB::table('clients')->orderBy('client_name')->get(['client_id', 'client_name']);
        $statuses = [];
        $rows = collect();
        $stats = [];
        $chartA = [];
        $chartB = [];
        $total = 0;

        if ($report === 'overview') {
            $overviewAnalytics = app(\App\Services\OverviewAnalytics::class)->summary($from, $to, $clientId);
            $shipments = DB::table('shipments as s')->whereNull('s.archived_at')->whereDate('s.created_at', '>=', $from)->whereDate('s.created_at', '<=', $to)
                ->when($clientId, fn ($query) => $query->where('s.client_id', $clientId));
            $stats['shipments'] = (clone $shipments)->count();
            $stats['clients'] = (clone $shipments)->distinct()->count('s.client_id');
            $stats['ongoing'] = DB::table('transactions as t')->join('shipments as s', 's.shipment_id', '=', 't.shipment_id')->whereNull('s.archived_at')->where('t.status', 'ongoing')
                ->whereDate('t.created_at', '>=', $from)->whereDate('t.created_at', '<=', $to)->when($clientId, fn ($query) => $query->where('t.client_id', $clientId))->count();
            $billing = DB::table('billings as b')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')->whereNull('s.archived_at')->leftJoin('v_billing_balance as v', 'v.billing_id', '=', 'b.billing_id')
                ->whereDate('b.created_at', '>=', $from)->whereDate('b.created_at', '<=', $to)->when($clientId, fn ($query) => $query->where('b.client_id', $clientId));
            $totals = (clone $billing)->selectRaw('COALESCE(SUM(b.total_amount),0) AS billed, COALESCE(SUM(v.amount_paid),0) AS paid, COALESCE(SUM(GREATEST(v.balance,0)),0) AS balance, COALESCE(SUM(CASE WHEN b.payment_status="unpaid" THEN 1 ELSE 0 END),0) AS unpaid')->first();
            $stats['billed'] = (float) $totals->billed;
            $stats['paid'] = (float) $totals->paid;
            $stats['balance'] = (float) $totals->balance;
            $stats['unpaid'] = (int) $totals->unpaid;
            $stats['verify'] = DB::table('payments as p')->join('billings as b', 'b.billing_id', '=', 'p.billing_id')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')->whereNull('s.archived_at')->where('p.verification_status', 'pending')
                ->whereDate('b.created_at', '>=', $from)->whereDate('b.created_at', '<=', $to)->when($clientId, fn ($query) => $query->where('b.client_id', $clientId))->count();
            $chartA = (clone $shipments)->select('s.current_status as label')->selectRaw('COUNT(*) AS value')->groupBy('s.current_status')->orderByDesc('value')->limit(8)->get()->map(fn ($row) => (array) $row)->all();
            $chartB = (clone $shipments)->selectRaw('DATE(s.created_at) AS day, COUNT(*) AS value')->groupByRaw('DATE(s.created_at)')->orderBy('day')->get()->map(fn ($row) => (array) $row)->all();
        } elseif ($report === 'shipments') {
            $base = DB::table('shipments as s')->join('clients as c', 'c.client_id', '=', 's.client_id')->leftJoin('users as u', 'u.user_id', '=', 's.assigned_staff_id')->whereNull('s.archived_at')
                ->whereDate('s.created_at', '>=', $from)->whereDate('s.created_at', '<=', $to)->when($clientId, fn ($query) => $query->where('c.client_id', $clientId));
            $statuses = DB::table('shipment_stages')->orderBy('sort_order')->get(['stage_name as value', 'stage_name as label'])->map(fn ($row) => (array) $row)->all();
            $shipmentAnalytics = app(\App\Services\ShipmentAnalytics::class)->summary($from, $to, $clientId);
            $stats = $this->groupCounts(clone $base, 's.current_status');
            $chartA = (clone $base)->selectRaw('DATE(s.created_at) AS day, COUNT(*) AS value')->groupByRaw('DATE(s.created_at)')->orderBy('day')->get()->map(fn ($row) => (array) $row)->all();
            $query = (clone $base)->when($filter !== '', fn ($q) => $q->where('s.current_status', $filter))
                ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('s.reference_no', 'like', '%'.$search.'%')->orWhere('s.bl_awb_no', 'like', '%'.$search.'%')->orWhere('c.client_name', 'like', '%'.$search.'%')));
            $total = (clone $query)->count('s.shipment_id');
            $rows = $export ? (clone $query)->select('s.shipment_id', 's.reference_no', 'c.client_name')->selectRaw('DATE(s.created_at) AS shipment_date')->addSelect('s.transaction_type', 's.mode', 's.current_status', 'u.full_name as staff_name', 's.eta_date')->orderByDesc('s.created_at')->orderByDesc('s.shipment_id')->get()->map(fn ($row) => (array) $row)->all()
                : (clone $query)->select('s.shipment_id', 's.reference_no', 'c.client_name')->selectRaw('DATE(s.created_at) AS shipment_date')->addSelect('s.transaction_type', 's.mode', 's.current_status', 'u.full_name as staff_name', 's.eta_date')->orderByDesc('s.created_at')->orderByDesc('s.shipment_id')->paginate(20)->withQueryString();
        } elseif ($report === 'clients') {
            $base = DB::table('clients as c')->leftJoin('shipments as s', fn ($join) => $join->on('s.client_id', '=', 'c.client_id')->whereNull('s.archived_at'))
                ->whereDate('c.created_at', '>=', $from)->whereDate('c.created_at', '<=', $to)->when($clientId, fn ($query) => $query->where('c.client_id', $clientId));
            $statuses = [['value' => 'active', 'label' => 'Active'], ['value' => 'inactive', 'label' => 'Inactive']];
            $clientAnalytics = app(\App\Services\ClientAnalytics::class)->summary($from, $to, $clientId);
            $stats = $this->groupCounts(clone $base, 'c.status', true);
            $chartA = (clone $base)->selectRaw('DATE(c.created_at) AS day, COUNT(DISTINCT c.client_id) AS value')->groupByRaw('DATE(c.created_at)')->orderBy('day')->get()->map(fn ($row) => (array) $row)->all();
            $query = (clone $base)->when($filter !== '', fn ($q) => $q->where('c.status', $filter))
                ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('c.client_name', 'like', '%'.$search.'%')->orWhere('c.email', 'like', '%'.$search.'%')));
            $total = (clone $query)->distinct()->count('c.client_id');
            $selection = (clone $query)->select('c.client_id', 'c.client_name', 'c.contact_person', 'c.email', 'c.phone', 'c.status')->selectRaw('DATE(c.created_at) AS created_date, COUNT(DISTINCT s.shipment_id) AS shipment_count')
                ->groupBy('c.client_id', 'c.client_name', 'c.contact_person', 'c.email', 'c.phone', 'c.status', 'c.created_at')->orderByDesc('c.created_at')->orderByDesc('c.client_id');
            $rows = $export ? $selection->get()->map(fn ($row) => (array) $row)->all() : $selection->paginate(20)->withQueryString();
        } elseif ($report === 'transactions') {
            $base = DB::table('transactions as t')->join('clients as c', 'c.client_id', '=', 't.client_id')->join('shipments as s', 's.shipment_id', '=', 't.shipment_id')->leftJoin('billings as b', 'b.billing_id', '=', 't.billing_id')->whereNull('s.archived_at')
                ->whereDate('t.created_at', '>=', $from)->whereDate('t.created_at', '<=', $to)->when($clientId, fn ($query) => $query->where('c.client_id', $clientId));
            $statuses = [['value' => 'pending', 'label' => 'Pending'], ['value' => 'ongoing', 'label' => 'Ongoing'], ['value' => 'completed', 'label' => 'Completed'], ['value' => 'cancelled', 'label' => 'Cancelled']];
            $stats = $this->groupCounts(clone $base, 't.status');
            $chartA = (clone $base)->selectRaw('DATE(t.created_at) AS day, COUNT(*) AS value')->groupByRaw('DATE(t.created_at)')->orderBy('day')->get()->map(fn ($row) => (array) $row)->all();
            $query = (clone $base)->when(in_array($filter, ['pending', 'ongoing', 'completed', 'cancelled'], true), fn ($q) => $q->where('t.status', $filter))
                ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('t.transaction_id', 'like', '%'.$search.'%')->orWhere('c.client_name', 'like', '%'.$search.'%')->orWhere('s.reference_no', 'like', '%'.$search.'%')->orWhere('b.billing_no', 'like', '%'.$search.'%')));
            $total = (clone $query)->count('t.transaction_id');
            $selection = (clone $query)->select('t.transaction_id', 't.shipment_id', 't.billing_id', 't.created_at', 'c.client_name', 's.reference_no', 'b.billing_no', 't.status')->selectRaw('DATE(t.created_at) AS created_date, DATE(t.completed_at) AS completed_date')->orderByDesc('t.created_at')->orderByDesc('t.transaction_id');
            $rows = $export ? $selection->get()->map(fn ($row) => (array) $row)->all() : $selection->paginate(20)->withQueryString();
            $transactionAnalytics = app(\App\Services\TransactionAnalytics::class)->summary($from, $to, $clientId);
        } elseif ($report === 'billing') {
            $base = DB::table('billings as b')->join('clients as c', 'c.client_id', '=', 'b.client_id')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')->leftJoin('v_billing_balance as v', 'v.billing_id', '=', 'b.billing_id')
                ->whereNull('s.archived_at')->whereDate('b.billing_date', '>=', $from)->whereDate('b.billing_date', '<=', $to)->when($clientId, fn ($query) => $query->where('c.client_id', $clientId));
            $analytics = app(\App\Services\BillingAnalytics::class)->summary($from, $to, $clientId);
            $statuses = [['value' => 'unpaid', 'label' => 'Unpaid'], ['value' => 'partial', 'label' => 'Partially Paid'], ['value' => 'paid', 'label' => 'Paid']];
            $stats = $this->groupCounts(clone $base, 'b.payment_status');
            $chartB = DB::table('payments as p')->join('billings as b', 'b.billing_id', '=', 'p.billing_id')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')->join('clients as c', 'c.client_id', '=', 'b.client_id')
                ->whereNull('s.archived_at')->whereDate('b.billing_date', '>=', $from)->whereDate('b.billing_date', '<=', $to)->when($clientId, fn ($query) => $query->where('c.client_id', $clientId))
                ->select('p.verification_status as label')->selectRaw('COUNT(*) AS value')->groupBy('p.verification_status')->orderByRaw("FIELD(p.verification_status, 'verified', 'pending', 'rejected')")->get()->map(fn ($row) => (array) $row)->all();
            $query = (clone $base)->when(in_array($filter, ['unpaid', 'partial', 'paid'], true), fn ($q) => $q->where('b.payment_status', $filter))
                ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('b.billing_no', 'like', '%'.$search.'%')->orWhere('c.client_name', 'like', '%'.$search.'%')->orWhere('s.reference_no', 'like', '%'.$search.'%')));
            $total = (clone $query)->count('b.billing_id');
            $selection = (clone $query)->select('b.billing_id', 'b.billing_no', 'c.client_name', 's.reference_no')->selectRaw('DATE(b.billing_date) AS billing_date')->addSelect('b.due_date', 'b.total_amount', 'b.payment_status')->selectRaw('COALESCE(v.amount_paid,0) AS verified_paid, COALESCE(v.balance,b.total_amount) AS balance')->orderByDesc('b.billing_date')->orderByDesc('b.billing_id');
            $rows = $export ? $selection->get()->map(fn ($row) => (array) $row)->all() : $selection->paginate(20)->withQueryString();
        } else {
            $base = DB::table('activity_log as a')->leftJoin('users as u', 'u.user_id', '=', 'a.performed_by')->whereDate('a.created_at', '>=', $from)->whereDate('a.created_at', '<=', $to);
            $statuses = DB::table('activity_log')->distinct()->orderBy('activity_type')->get(['activity_type as value'])->map(fn ($row) => ['value' => $row->value, 'label' => $row->value])->all();
            array_unshift($statuses, ['value' => 'no_signins', 'label' => 'All except sign-ins']);
            $activityAnalytics = app(\App\Services\ActivityAnalytics::class)->summary($from, $to);
            $stats = $this->groupCounts(clone $base, 'a.activity_type');
            $chartA = (clone $base)->selectRaw('DATE(a.created_at) AS day, COUNT(*) AS value')->groupByRaw('DATE(a.created_at)')->orderBy('day')->get()->map(fn ($row) => (array) $row)->all();
            $query = (clone $base)->when($filter === 'no_signins', fn ($q) => $q->where(fn ($sub) => $sub->whereNull('a.details_json')
                ->orWhereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(a.details_json, '$.action')), '') NOT IN ('login', 'logout')")))
                ->when($filter !== '' && $filter !== 'no_signins', fn ($q) => $q->where('a.activity_type', $filter))
                ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('a.description', 'like', '%'.$search.'%')->orWhere('a.activity_type', 'like', '%'.$search.'%')->orWhereRaw('COALESCE(a.performed_by_name,u.full_name) LIKE ?', ['%'.$search.'%'])));
            $total = (clone $query)->count('a.activity_id');
            $selection = (clone $query)->select('a.created_at', 'a.activity_type', 'a.description')->selectRaw("COALESCE(a.performed_by_name,u.full_name,'System') AS actor, COALESCE(a.performed_by_role,u.role,'system') AS actor_role")->orderByDesc('a.created_at')->orderByDesc('a.activity_id');
            $rows = $export ? $selection->get()->map(fn ($row) => (array) $row)->all() : $selection->paginate(20)->withQueryString();
        }

        if ($export && $report === 'billing' && $request->query('part') === 'summary') {
            return $this->csv('billing-summary', $this->billingSummaryRows($analytics, $from, $to));
        }
        if ($export && $report === 'clients' && $request->query('part') === 'summary') {
            return $this->csv('client-summary', $this->clientSummaryRows($clientAnalytics, $from, $to));
        }
        if ($export && $report === 'activity' && $request->query('part') === 'summary') {
            return $this->csv('activity-summary', $this->activitySummaryRows($activityAnalytics, $from, $to));
        }
        if ($export && $report === 'transactions' && $request->query('part') === 'summary') {
            return $this->csv('transaction-summary', $this->transactionSummaryRows($transactionAnalytics, $from, $to));
        }
        if ($export && $report === 'shipments' && $request->query('part') === 'summary') {
            return $this->csv('shipment-summary', $this->shipmentSummaryRows($shipmentAnalytics, $from, $to));
        }

        if ($request->query('export') === 'csv') {
            $exportRows = $report === 'overview' ? $this->overviewSummaryRows($overviewAnalytics, $from, $to) : ($report === 'overview-legacy' ? [
                ['Metric' => 'Shipments created', 'Value' => $stats['shipments']], ['Metric' => 'Clients with shipments', 'Value' => $stats['clients']],
                ['Metric' => 'Ongoing transactions', 'Value' => $stats['ongoing']], ['Metric' => 'Total billed', 'Value' => number_format($stats['billed'], 2, '.', '')],
                ['Metric' => 'Verified payments', 'Value' => number_format($stats['paid'], 2, '.', '')], ['Metric' => 'Outstanding balance', 'Value' => number_format($stats['balance'], 2, '.', '')],
                ['Metric' => 'Unpaid bills', 'Value' => $stats['unpaid']], ['Metric' => 'Payments pending verification', 'Value' => $stats['verify']],
            ] : $rows);

            return $this->csv($report, $exportRows);
        }

        $maxStat = 1;
        foreach (array_merge($report === 'overview' ? [] : $stats, $chartA, $chartB) as $point) {
            $maxStat = max($maxStat, (int) ($point['value'] ?? 0));
        }
        $scopeLabel = $clientId ? 'Selected client' : 'Organization-wide';

        // Chart.js payloads keyed by canvas id (same contract as the prototype's reports.php).
        $series = fn (array $points, string $labelKey): array => [
            'labels' => array_column($points, $labelKey),
            'values' => array_map('intval', array_column($points, 'value')),
        ];
        if ($report === 'overview') {
            $chartPayload = [
                'overview-stage' => ['type' => 'doughnut'] + $series($chartA, 'label'),
                'overview-daily' => ['type' => 'line'] + $series($chartB, 'day'),
            ];
            $chartPayload = $this->overviewCharts($overviewAnalytics);
        } else {
            $chartPayload = ['report-status' => ['type' => $report === 'activity' ? 'bar' : 'doughnut'] + $series($stats, 'label')];
            if ($report === 'billing') {
                $chartPayload = $this->billingCharts($analytics);
            } elseif ($report === 'shipments') {
                $chartPayload = $this->shipmentCharts($shipmentAnalytics);
            } elseif ($report === 'clients') {
                $chartPayload = $this->clientCharts($clientAnalytics);
            } elseif ($report === 'transactions') {
                $chartPayload = $this->transactionCharts($transactionAnalytics);
            } elseif ($report === 'activity') {
                $chartPayload = $this->activityCharts($activityAnalytics);
            } else {
                $chartPayload['report-daily'] = ['type' => 'line'] + $series($chartA, 'day');
            }
        }

        $analytics ??= null;
        $shipmentAnalytics ??= null;
        $clientAnalytics ??= null;
        $transactionAnalytics ??= null;
        $activityAnalytics ??= null;
        $overviewAnalytics ??= null;

        return view('admin.reports.index', compact('report', 'from', 'to', 'clientId', 'filter', 'search', 'labels', 'tabs', 'clients', 'statuses', 'rows', 'stats', 'chartA', 'chartB', 'total', 'maxStat', 'scopeLabel', 'chartPayload', 'analytics', 'shipmentAnalytics', 'clientAnalytics', 'transactionAnalytics', 'activityAnalytics', 'overviewAnalytics'));
    }

    /** Chart.js payload for the overview: service revenue and collected (bars) with shipments (line) */
    private function overviewCharts(array $a): array
    {
        $currency = \App\Support\Money::currency();
        $rate = app(\App\Services\ExchangeRates::class)->rate($currency) ?? 1.0;

        return [
            'overview-trend' => [
                'type' => 'money-bar', 'symbol' => \App\Support\Money::symbol($currency), 'currency' => $currency,
                'labels' => array_map(fn ($m) => CarbonImmutable::parse($m['month'].'-01')->format('M y'), $a['trend']),
                'datasets' => [
                    ['label' => 'Service revenue', 'values' => array_map(fn ($m) => round($m['revenue'] * $rate, 2), $a['trend'])],
                    ['label' => 'Collected', 'values' => array_map(fn ($m) => round($m['collected'] * $rate, 2), $a['trend'])],
                    ['label' => 'Shipments opened', 'line' => true, 'values' => array_column($a['trend'], 'shipments')],
                ],
            ],
        ];
    }

    /** Headline figures, attention items and trend for the overview CSV (amounts in PHP) */
    private function overviewSummaryRows(array $a, string $from, string $to): array
    {
        $k = $a['kpis'];
        $n = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $blank = ['Section' => '', 'Item' => '', 'Value' => '', 'Previous period' => '', 'Amount (PHP)' => ''];
        $rows = [['Section' => 'Headline', 'Item' => 'Period', 'Value' => $from.' to '.$to] + $blank];
        foreach ([
            ['Service revenue (PHP)', $n($k['revenue']), $n($k['revenue_prev'])], ['Collected (PHP)', $n($k['collected']), $n($k['collected_prev'])],
            ['Collection rate (%)', $k['collection_rate'], ''], ['Owed to the business today (PHP)', $n($k['outstanding']), ''], ['Overdue today (PHP)', $n($k['overdue']), ''],
            ['Shipments opened', $k['opened'], $k['opened_prev']], ['Shipments delivered', $k['delivered'], $k['delivered_prev']],
            ['On-time delivery (%)', $k['on_time'], $k['on_time_prev']], ['Active clients', $k['active_clients'], $k['active_clients_prev']],
            ['Open jobs today', $k['open_jobs'], ''], ['Open jobs over 30 days', $k['open_jobs_old'], ''],
        ] as [$item, $value, $prev]) {
            $rows[] = ['Section' => 'Headline', 'Item' => $item, 'Value' => $value ?? '', 'Previous period' => $prev ?? ''] + $blank;
        }
        foreach ($a['attention'] as $item) {
            $rows[] = ['Section' => 'Needs attention', 'Item' => $item['label'], 'Value' => $item['count'], 'Amount (PHP)' => $n($item['amount'])] + $blank;
        }
        foreach ($a['trend'] as $m) {
            $rows[] = ['Section' => 'Monthly trend', 'Item' => $m['month'], 'Value' => $m['shipments'].' shipments', 'Amount (PHP)' => $n($m['revenue']).' revenue / '.$n($m['collected']).' collected'] + $blank;
        }

        return $rows;
    }

    /** Chart.js payloads for the activity report (counts) */
    private function activityCharts(array $a): array
    {
        $count = ['type' => 'money-bar', 'symbol' => '', 'currency' => 'COUNT'];

        return [
            'act-daily' => $count + [
                'stacked' => true, 'colors' => ['#395886', '#dc2626', '#cbd5e1'],
                'labels' => array_map(fn ($d) => CarbonImmutable::parse($d['day'])->format('M j'), $a['daily']),
                'datasets' => [
                    ['label' => 'Everyday work', 'values' => array_column($a['daily'], 'work')],
                    ['label' => 'Sensitive', 'values' => array_column($a['daily'], 'sensitive')],
                    ['label' => 'Sign-ins and sign-outs', 'values' => array_column($a['daily'], 'signins')],
                ],
            ],
            'act-hours' => $count + [
                'colors' => array_map(fn ($h) => ($h < \App\Services\ActivityAnalytics::OFFICE_START || $h >= \App\Services\ActivityAnalytics::OFFICE_END) ? '#f97316' : '#395886', range(0, 23)),
                'labels' => array_map(fn ($h) => CarbonImmutable::today()->setTime($h, 0)->format('ga'), range(0, 23)),
                'datasets' => [['label' => 'Actions', 'values' => $a['hours']]],
            ],
            'act-weekdays' => $count + [
                'colors' => ['#395886', '#395886', '#395886', '#395886', '#395886', '#f97316', '#f97316'],
                'labels' => array_keys($a['weekdays']),
                'datasets' => [['label' => 'Actions', 'values' => array_values($a['weekdays'])]],
            ],
        ];
    }

    /** Key figures, users and sensitive actions for the activity summary CSV */
    private function activitySummaryRows(array $a, string $from, string $to): array
    {
        $k = $a['kpis'];
        $blank = ['Section' => '', 'Item' => '', 'Value' => '', 'Previous period' => '', 'User' => '', 'Role' => '', 'When' => ''];
        $rows = [['Section' => 'Key figures', 'Item' => 'Period', 'Value' => $from.' to '.$to] + $blank];
        foreach (['total' => 'All records', 'work' => 'Actions (excluding sign-ins)', 'sensitive' => 'Sensitive actions', 'users' => 'Active users',
            'signins' => 'Sign-ins', 'after_hours' => 'After-hours actions'] as $key => $label) {
            $rows[] = ['Section' => 'Key figures', 'Item' => $label, 'Value' => $k[$key], 'Previous period' => $k['prev'][$key]] + $blank;
        }
        foreach ($a['users'] as $u) {
            $rows[] = ['Section' => 'By user', 'Item' => 'Actions '.$u['actions'].' · sensitive '.$u['sensitive'].' · after hours '.$u['after_hours'].' · sign-ins '.$u['signins'],
                'Value' => $u['sensitive'], 'Previous period' => $u['sensitive_prev'], 'User' => $u['user'], 'Role' => $u['role'], 'When' => $u['last_seen']] + $blank;
        }
        foreach ($a['sensitive_list'] as $e) {
            $rows[] = ['Section' => 'Sensitive action'.($e->after_hours ? ' (after hours)' : ''), 'Item' => $e->activity_type, 'Value' => $e->description,
                'User' => $e->actor, 'Role' => $e->actor_role, 'When' => $e->created_at] + $blank;
        }

        return $rows;
    }

    /** Chart.js payloads for the transaction report (counts, no currency) */
    private function transactionCharts(array $a): array
    {
        $count = ['type' => 'money-bar', 'symbol' => '', 'currency' => 'COUNT'];

        return [
            'txn-trend' => $count + [
                'labels' => array_map(fn ($m) => CarbonImmutable::parse($m['month'].'-01')->format('M y'), $a['trend']),
                'datasets' => [
                    ['label' => 'Opened', 'values' => array_column($a['trend'], 'opened')],
                    ['label' => 'Completed', 'values' => array_column($a['trend'], 'completed')],
                ],
            ],
            'txn-backlog' => $count + [
                'colors' => ['#22c55e', '#eab308', '#f97316', '#dc2626'],
                'labels' => array_values(\App\Services\TransactionAnalytics::BACKLOG_BUCKETS),
                'datasets' => [['label' => 'Open jobs', 'values' => array_column(array_values($a['backlog']), 'count')]],
            ],
            'txn-turnaround' => $count + [
                'colors' => '#395886',
                'labels' => array_values(\App\Services\TransactionAnalytics::TURNAROUND_BUCKETS),
                'datasets' => [['label' => 'Jobs completed', 'values' => array_values($a['turnaround'])]],
            ],
        ];
    }

    /** Key figures, backlog and close-out issues for the transaction summary CSV (amounts in PHP) */
    private function transactionSummaryRows(array $a, string $from, string $to): array
    {
        $k = $a['kpis'];
        $n = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $blank = ['Section' => '', 'Item' => '', 'Value' => '', 'Reference' => '', 'Client' => '', 'Status' => '', 'Amount (PHP)' => ''];
        $rows = [];
        foreach ([
            ['Period', $from.' to '.$to], ['Jobs opened', $k['opened']], ['Jobs opened, previous period', $k['opened_prev']],
            ['Jobs completed', $k['completed']], ['Jobs completed, previous period', $k['completed_prev']],
            ['Average turnaround (days)', $k['turnaround']], ['Median turnaround (days)', $k['turnaround_median']],
            ['Cancellation rate (%)', $k['cancel_rate']], ['Open backlog (today)', $k['backlog']], ['Open over 30 days', $k['backlog_old']],
            ['Value of open jobs (PHP)', $n($k['backlog_value'])], ['Average completed job value (PHP)', $n($k['avg_value'])],
            ['Completed job value (PHP)', $n($k['completed_value'])], ['Close-out issues', $k['issues']],
        ] as [$item, $value]) {
            $rows[] = ['Section' => 'Key figures', 'Item' => $item, 'Value' => $value ?? ''] + $blank;
        }
        foreach (\App\Services\TransactionAnalytics::BACKLOG_BUCKETS as $key => $label) {
            $rows[] = ['Section' => 'Backlog age', 'Item' => $label, 'Value' => $a['backlog'][$key]['count'], 'Amount (PHP)' => $n($a['backlog'][$key]['value'])] + $blank;
        }
        foreach (['not_closed' => 'Delivered, not closed', 'unpaid' => 'Completed, balance due', 'no_bill' => 'No bill'] as $key => $label) {
            foreach ($a['issues'][$key]['list'] as $j) {
                $rows[] = ['Section' => 'Close-out issue', 'Item' => $label, 'Value' => 'TXN-'.$j->transaction_id, 'Reference' => $j->reference_no, 'Client' => $j->client_name,
                    'Status' => $j->status, 'Amount (PHP)' => $n($key === 'unpaid' ? $j->balance : $j->billed)] + $blank;
            }
        }

        return $rows;
    }

    /** Chart.js payloads for the client report */
    private function clientCharts(array $a): array
    {
        $currency = \App\Support\Money::currency();
        $rate = app(\App\Services\ExchangeRates::class)->rate($currency) ?? 1.0;

        return [
            'client-trend' => [
                'type' => 'money-bar', 'symbol' => '', 'currency' => 'COUNT',
                'labels' => array_map(fn ($m) => CarbonImmutable::parse($m['month'].'-01')->format('M y'), $a['trend']),
                'datasets' => [
                    ['label' => 'Active clients', 'values' => array_column($a['trend'], 'active')],
                    ['label' => 'New clients', 'values' => array_column($a['trend'], 'new')],
                ],
            ],
            'client-concentration' => [
                'type' => 'money-bar', 'horizontal' => true, 'colors' => '#395886',
                'symbol' => \App\Support\Money::symbol($currency), 'currency' => $currency,
                'labels' => array_column($a['concentration'], 'client'),
                'datasets' => [['label' => 'Service revenue', 'values' => array_map(fn ($r) => round($r['revenue'] * $rate, 2), $a['concentration'])]],
            ],
        ];
    }

    /** Key figures and per-client scorecard for the client summary CSV (amounts in PHP) */
    private function clientSummaryRows(array $a, string $from, string $to): array
    {
        $k = $a['kpis'];
        $n = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $rows = [];
        foreach ([
            ['Period', $from.' to '.$to], ['Active clients', $k['active']], ['Active clients, previous period', $k['active_prev']],
            ['New clients', $k['new']], ['New clients, previous period', $k['new_prev']], ['Repeat rate (%)', $k['repeat_rate']],
            ['Service revenue per client (PHP)', $n($k['revenue_per_client'])], ['Top 5 share of service revenue (%)', $k['top5_share']],
            ['Clients with overdue bills', $k['with_overdue']], ['Going quiet (no shipment in '.\App\Services\ClientAnalytics::QUIET_DAYS.' days)', $k['quiet']],
            ['Active clients not ID-verified', $k['unverified']],
        ] as [$item, $value]) {
            $rows[] = ['Client' => '', 'Item' => $item, 'Value' => $value ?? '', 'Shipments' => '', 'Billed (PHP)' => '', 'Service revenue (PHP)' => '', 'Collected (PHP)' => '', 'Outstanding (PHP)' => '', 'Overdue (PHP)' => '', 'Avg days to pay' => '', 'Last shipment' => ''];
        }
        foreach ($a['scorecard'] as $r) {
            $rows[] = ['Client' => $r['client'], 'Item' => 'Scorecard', 'Value' => '', 'Shipments' => $r['shipments'], 'Billed (PHP)' => $n($r['billed']), 'Service revenue (PHP)' => $n($r['revenue']),
                'Collected (PHP)' => $n($r['collected']), 'Outstanding (PHP)' => $n($r['outstanding']), 'Overdue (PHP)' => $n($r['overdue']), 'Avg days to pay' => $r['pay_days'] ?? '', 'Last shipment' => $r['last_shipment'] ?? ''];
        }
        foreach ($a['quiet_list'] as $r) {
            $rows[] = ['Client' => $r['client'], 'Item' => 'Going quiet', 'Value' => $r['days_since'].' days since last shipment', 'Shipments' => '', 'Billed (PHP)' => '', 'Service revenue (PHP)' => '', 'Collected (PHP)' => '', 'Outstanding (PHP)' => $n($r['outstanding']), 'Overdue (PHP)' => $n($r['overdue']), 'Avg days to pay' => '', 'Last shipment' => $r['last_shipment'] ?? ''];
        }

        return $rows;
    }

    /** Chart.js payloads for the shipment report (counts and days, no currency) */
    private function shipmentCharts(array $a): array
    {
        return [
            'shipment-trend' => [
                'type' => 'money-bar', 'symbol' => '', 'currency' => 'COUNT',
                'labels' => array_map(fn ($m) => CarbonImmutable::parse($m['month'].'-01')->format('M y'), $a['trend']),
                'datasets' => [
                    ['label' => 'Opened', 'values' => array_column($a['trend'], 'opened')],
                    ['label' => 'Delivered', 'values' => array_column($a['trend'], 'delivered')],
                ],
            ],
            'shipment-stages' => [
                'type' => 'money-bar', 'symbol' => '', 'suffix' => ' days', 'currency' => 'DAYS',
                'labels' => array_column($a['stages'], 'stage'),
                'datasets' => [['label' => 'Average days', 'values' => array_column($a['stages'], 'days')]],
                'colors' => '#395886',
                'horizontal' => true,
            ],
            'shipment-lanes' => [
                'type' => 'money-doughnut', 'symbol' => '', 'suffix' => ' shipments', 'currency' => 'COUNT',
                'labels' => array_column($a['lanes'], 'label'),
                'values' => array_column($a['lanes'], 'count'),
                'colors' => ['#38a6a0', '#f0c23a', '#f08a3a', '#e16b6b'],
            ],
        ];
    }

    /** Key figures for the shipment summary CSV */
    private function shipmentSummaryRows(array $a, string $from, string $to): array
    {
        $k = $a['kpis'];
        $row = fn ($section, $item, $value, $count = '') => ['Section' => $section, 'Item' => $item, 'Value' => $value ?? '', 'Count' => $count];
        $rows = [
            $row('Period', 'From – to', $from.' to '.$to),
            $row('Key figures', 'Opened', $k['opened']), $row('Key figures', 'Opened, previous period', $k['opened_prev']),
            $row('Key figures', 'Cleared by Customs', $k['cleared']), $row('Key figures', 'Cleared, previous period', $k['cleared_prev']),
            $row('Key figures', 'Delivered', $k['delivered']), $row('Key figures', 'Delivered, previous period', $k['delivered_prev']),
            $row('Key figures', 'On-time delivery (%)', $k['on_time']), $row('Key figures', 'Average clearance days (arrival to cleared)', $k['clearance_days']),
            $row('Today', 'Open shipments', $k['open']), $row('Today', 'On hold', $k['on_hold']),
            $row('Today', 'Free-time risk (past or within 3 days)', $k['free_time_risk']), $row('Today', 'Past delivery due date', $k['late']),
            $row('Cargo volume', 'CBM', $a['volume']['cbm']), $row('Cargo volume', 'Gross weight', $a['volume']['weight']), $row('Cargo volume', 'Packages', $a['volume']['packages']),
        ];
        foreach ($a['stages'] as $r) {
            $rows[] = $row('Average days per stage', 'To '.$r['stage'], $r['days'], $r['count']);
        }
        foreach ($a['lanes'] as $r) {
            $rows[] = $row('Examination lanes (cleared)', $r['label'].' lane, avg clearance days', $r['days'], $r['count']);
        }
        foreach (['type' => 'Transaction type', 'mode' => 'Mode', 'ports' => 'Port of discharge'] as $key => $label) {
            foreach ($a['mix'][$key] as $name => $count) {
                $rows[] = $row($label, $name, '', $count);
            }
        }
        foreach ($a['top_clients'] as $r) {
            $rows[] = $row('Top clients', $r['client'], $r['cbm'].' CBM', $r['shipments']);
        }
        foreach ($a['staff'] as $r) {
            $rows[] = $row('Staff workload', $r['staff'], 'open '.$r['open'].', late '.$r['late'].', delivered '.$r['delivered'], $r['cycle_days'] === null ? '' : $r['cycle_days'].' days avg');
        }
        foreach ($a['free_time'] as $s) {
            $rows[] = $row('Free-time risk', $s->reference_no.' · '.$s->client_name, $s->free_days_left < 0 ? abs($s->free_days_left).' days past free time' : $s->free_days_left.' days left');
        }
        foreach ($a['late_list'] as $s) {
            $rows[] = $row('Late', $s->reference_no.' · '.$s->client_name, $s->days_late.' days late · '.$s->current_status);
        }

        return $rows;
    }

    /** Chart.js payloads for the billing report, in the viewer's display currency */
    private function billingCharts(array $a): array
    {
        $currency = \App\Support\Money::currency();
        $rate = app(\App\Services\ExchangeRates::class)->rate($currency) ?? 1.0;
        $money = fn ($v) => round((float) $v * $rate, 2);
        $fmt = ['symbol' => \App\Support\Money::symbol($currency), 'currency' => $currency];

        return [
            'billing-trend' => $fmt + [
                'type' => 'money-bar',
                'labels' => array_map(fn ($m) => CarbonImmutable::parse($m['month'].'-01')->format('M y'), $a['trend']),
                'datasets' => [
                    ['label' => 'Billed', 'values' => array_map(fn ($m) => $money($m['billed']), $a['trend'])],
                    ['label' => 'Collected', 'values' => array_map(fn ($m) => $money($m['collected']), $a['trend'])],
                ],
            ],
            'billing-aging' => $fmt + [
                'type' => 'money-bar',
                'labels' => array_values(\App\Services\BillingAnalytics::AGING_BUCKETS),
                'datasets' => [['label' => 'Open balance', 'values' => array_map(fn ($b) => $money($b['amount']), array_values($a['aging']))]],
                'colors' => ['#38a6a0', '#f0a33a', '#e8894a', '#e16b6b', '#b23b3b'],
            ],
            'billing-charges' => $fmt + [
                'type' => 'money-doughnut',
                'labels' => array_column($a['charge_types'], 'type'),
                'values' => array_map($money, array_column($a['charge_types'], 'amount')),
            ],
        ];
    }

    /** Key figures for the billing summary CSV (amounts in PHP) */
    private function billingSummaryRows(array $a, string $from, string $to): array
    {
        $k = $a['kpis'];
        $n = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $rows = [
            ['Section' => 'Period', 'Item' => 'From – to', 'Value' => $from.' to '.$to, 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Billed (PHP)', 'Value' => $n($k['billed']), 'Count' => $k['bills']],
            ['Section' => 'Key figures', 'Item' => 'Billed, previous period (PHP)', 'Value' => $n($k['billed_prev']), 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Service revenue, excl. duties and taxes (PHP)', 'Value' => $n($k['service_revenue']), 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Collected (PHP)', 'Value' => $n($k['collected']), 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Collected, previous period (PHP)', 'Value' => $n($k['collected_prev']), 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Collection rate (%)', 'Value' => $k['collection_rate'] ?? '', 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Outstanding today (PHP)', 'Value' => $n($k['outstanding']), 'Count' => $k['open_bills']],
            ['Section' => 'Key figures', 'Item' => 'Overdue today (PHP)', 'Value' => $n($k['overdue']), 'Count' => $k['overdue_bills']],
            ['Section' => 'Key figures', 'Item' => 'DSO (days)', 'Value' => $k['dso'] ?? '', 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Average days to pay', 'Value' => $k['avg_days_to_pay'] ?? '', 'Count' => ''],
            ['Section' => 'Key figures', 'Item' => 'Average days to verify a payment', 'Value' => $k['avg_days_to_verify'] ?? '', 'Count' => ''],
        ];
        foreach (\App\Services\BillingAnalytics::AGING_BUCKETS as $key => $label) {
            $rows[] = ['Section' => 'Aging (today)', 'Item' => $label, 'Value' => $n($a['aging'][$key]['amount']), 'Count' => $a['aging'][$key]['count']];
        }
        foreach ($a['charge_types'] as $row) {
            $rows[] = ['Section' => 'Billed by charge type', 'Item' => $row['type'].($row['pass_through'] ? ' (pass-through)' : ''), 'Value' => $n($row['amount']), 'Count' => ''];
        }
        foreach ($a['top_billed'] as $row) {
            $rows[] = ['Section' => 'Top clients by billed', 'Item' => $row['client'], 'Value' => $n($row['amount']), 'Count' => $row['bills']];
        }
        foreach ($a['top_overdue'] as $row) {
            $rows[] = ['Section' => 'Top clients by overdue', 'Item' => $row['client'], 'Value' => $n($row['amount']), 'Count' => $row['bills']];
        }
        foreach ($a['methods'] as $row) {
            $rows[] = ['Section' => 'Collected by method', 'Item' => $row['method'], 'Value' => $n($row['amount']), 'Count' => $row['count']];
        }
        foreach ($a['pipeline'] as $status => $row) {
            $rows[] = ['Section' => 'Payments recorded', 'Item' => ucfirst($status), 'Value' => $n($row['amount']), 'Count' => $row['count']];
        }
        $rows[] = ['Section' => 'Unbilled work', 'Item' => 'Released or delivered shipments with no bill', 'Value' => '', 'Count' => $a['unbilled']['count']];

        return $rows;
    }

    private function validDate(string $date): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date);

            return $parsed && $parsed->format('Y-m-d') === $date ? $date : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function groupCounts($query, string $column, bool $distinct = false): array
    {
        $count = $distinct ? 'COUNT(DISTINCT c.client_id)' : 'COUNT(*)';

        return $query->selectRaw($column.' AS label, '.$count.' AS value')->groupBy($column)->orderBy('label')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function csv(string $report, array $rows): StreamedResponse
    {
        $headers = $rows ? array_keys((array) $rows[0]) : ['No records'];

        return response()->streamDownload(function () use ($headers, $rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers, ',', '"', '');
            foreach ($rows as $row) {
                $values = array_map(function ($value): string {
                    $value = (string) ($value ?? '');
                    if (preg_match('/^[\s]*[=+@\-]/', $value)) {
                        $value = "'".$value;
                    }

                    return $value;
                }, array_values((array) $row));
                fputcsv($output, $values, ',', '"', '');
            }
            fclose($output);
        }, $report.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8', 'X-Content-Type-Options' => 'nosniff']);
    }
}

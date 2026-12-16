<?php

/*
 * FILE PURPOSE
 * File   : app/Services/OverviewAnalytics.php
 * Feature: Reports - Overview
 * Purpose: The executive summary. Reuses the five report services so every number here matches the
 *          report it links to: headline figures vs the previous period, what needs attention today,
 *          a 12-month trend (service revenue, collections, shipments) and a snapshot per report.
 *
 * Definitions: see BillingAnalytics, ShipmentAnalytics, ClientAnalytics, TransactionAnalytics and
 * ActivityAnalytics. Activity is organization-wide, so it is left out when one client is selected.
 */

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class OverviewAnalytics
{
    public function summary(string $from, string $to, int $clientId = 0, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $billing = app(BillingAnalytics::class)->summary($from, $to, $clientId, $today);
        $shipments = app(ShipmentAnalytics::class)->summary($from, $to, $clientId, $today);
        $clients = app(ClientAnalytics::class)->summary($from, $to, $clientId, $today);
        $transactions = app(TransactionAnalytics::class)->summary($from, $to, $clientId, $today);
        $activity = $clientId ? null : app(ActivityAnalytics::class)->summary($from, $to);

        $b = $billing['kpis'];
        $s = $shipments['kpis'];
        $c = $clients['kpis'];
        $t = $transactions['kpis'];
        $pending = $this->pendingPayments($clientId);

        $attention = [
            ['key' => 'overdue', 'label' => 'Overdue bills', 'count' => $b['overdue_bills'] ?? 0, 'amount' => $b['overdue'], 'report' => 'billing'],
            ['key' => 'verify', 'label' => 'Payments waiting for verification', 'count' => $pending['count'], 'amount' => $pending['amount'], 'report' => 'review'],
            ['key' => 'unpaid_closed', 'label' => 'Completed jobs with a balance due', 'count' => $transactions['issues']['unpaid']['count'], 'amount' => $transactions['issues']['unpaid']['amount'], 'report' => 'transactions'],
            ['key' => 'not_closed', 'label' => 'Delivered shipments not closed', 'count' => $transactions['issues']['not_closed']['count'], 'amount' => null, 'report' => 'transactions'],
            ['key' => 'free_time', 'label' => 'Shipments past free time', 'count' => $s['free_time_past'], 'amount' => null, 'report' => 'shipments'],
            ['key' => 'late', 'label' => 'Late deliveries (open, past due date)', 'count' => $s['late'], 'amount' => null, 'report' => 'shipments'],
            ['key' => 'quiet', 'label' => 'Clients going quiet', 'count' => $c['quiet'], 'amount' => null, 'report' => 'clients'],
        ];
        if ($activity) {
            $attention[] = ['key' => 'unusual', 'label' => 'Users with unusual sensitive activity', 'count' => $activity['kpis']['unusual'], 'amount' => null, 'report' => 'activity'];
        }

        return [
            'period' => $billing['period'],
            'kpis' => [
                'revenue' => $b['service_revenue'], 'revenue_prev' => $b['service_revenue_prev'],
                'collected' => $b['collected'], 'collected_prev' => $b['collected_prev'], 'collection_rate' => $b['collection_rate'],
                'outstanding' => $b['outstanding'], 'overdue' => $b['overdue'],
                'opened' => $s['opened'], 'opened_prev' => $s['opened_prev'],
                'delivered' => $s['delivered'], 'delivered_prev' => $s['delivered_prev'],
                'on_time' => $s['on_time'], 'on_time_prev' => $s['on_time_prev'],
                'active_clients' => $c['active'], 'active_clients_prev' => $c['active_prev'],
                'open_jobs' => $t['backlog'], 'open_jobs_old' => $t['backlog_old'],
            ],
            'attention' => $attention,
            'trend' => $this->trend($billing['trend'], $shipments['trend'], $clientId),
            'snapshot' => [
                'shipments' => [['Open shipments', number_format($s['open'])], ['On hold', number_format($s['on_hold'])], ['Avg clearance', $s['clearance_days'] === null ? '—' : number_format($s['clearance_days'], 1).' days']],
                'clients' => [['New clients', number_format($c['new'])], ['Repeat rate', $c['repeat_rate'] === null ? '—' : number_format($c['repeat_rate'], 1).'%'], ['Top 5 share', $c['top5_share'] === null ? '—' : number_format($c['top5_share'], 1).'%']],
                'transactions' => [['Completed', number_format($t['completed'])], ['Avg turnaround', $t['turnaround'] === null ? '—' : number_format($t['turnaround'], 1).' days'], ['Close-out issues', number_format($t['issues'])]],
                'billing' => [['Billed (incl. duties)', ['money' => $b['billed']]], ['Days sales outstanding', $b['dso'] === null ? '—' : number_format($b['dso']).' days'], ['Overdue share', $b['overdue_share'] === null ? '—' : number_format($b['overdue_share'], 1).'%']],
                'activity' => $activity ? [['Actions', number_format($activity['kpis']['work'])], ['Sensitive actions', number_format($activity['kpis']['sensitive'])], ['After hours', number_format($activity['kpis']['after_hours'])]] : null,
            ],
        ];
    }

    private function pendingPayments(int $clientId): array
    {
        $row = DB::table('payments as p')->join('billings as b', 'b.billing_id', '=', 'p.billing_id')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')
            ->whereNull('s.archived_at')->where('p.verification_status', 'pending')->when($clientId, fn ($q) => $q->where('b.client_id', $clientId))
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(p.amount), 0) AS amount')->first();

        return ['count' => (int) $row->n, 'amount' => (float) $row->amount];
    }

    /** Service revenue (billed less duties and taxes), collected and shipments opened, per month */
    private function trend(array $billingTrend, array $shipmentTrend, int $clientId): array
    {
        $months = array_column($billingTrend, 'month');
        $passThrough = [];
        if ($months) {
            $start = $months[0].'-01';
            $end = CarbonImmutable::parse(end($months).'-01')->endOfMonth()->toDateString();
            DB::table('billing_items as i')->join('billings as b', 'b.billing_id', '=', 'i.billing_id')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')
                ->whereNull('s.archived_at')->whereDate('b.billing_date', '>=', $start)->whereDate('b.billing_date', '<=', $end)
                ->when($clientId, fn ($q) => $q->where('b.client_id', $clientId))
                ->get(['i.charge_type', 'i.amount', 'b.billing_date'])
                ->filter(fn ($i) => in_array(strtolower(trim((string) $i->charge_type)), BillingAnalytics::PASS_THROUGH, true))
                ->each(function ($i) use (&$passThrough): void {
                    $key = substr((string) $i->billing_date, 0, 7);
                    $passThrough[$key] = ($passThrough[$key] ?? 0) + (float) $i->amount;
                });
        }
        $opened = array_column($shipmentTrend, 'opened', 'month');

        return array_map(fn ($m) => [
            'month' => $m['month'],
            'revenue' => round((float) $m['billed'] - ($passThrough[$m['month']] ?? 0), 2),
            'collected' => (float) $m['collected'],
            'shipments' => (int) ($opened[$m['month']] ?? 0),
        ], $billingTrend);
    }
}

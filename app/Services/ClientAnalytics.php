<?php

/*
 * FILE PURPOSE
 * File   : app/Services/ClientAnalytics.php
 * Feature: Reports - Clients
 * Purpose: The client figures a business reads: active and new clients (vs the previous period),
 *          repeat rate, revenue per client, how concentrated revenue is in a few clients, a scorecard
 *          per client (shipments, billed, service revenue, collected, overdue, days to pay, last
 *          shipment), clients going quiet, and clients not verified yet.
 *
 * Definitions (archived shipments left out; amounts in PHP):
 *  - Active client : opened a shipment in the period.        New client: their first shipment ever is in the period.
 *  - Repeat rate   : active clients with 2 or more shipments in the period.
 *  - Service revenue: billed less duties and taxes (see BillingAnalytics::PASS_THROUGH).
 *  - Concentration : share of the period's service revenue from the top 5 clients (high = risky).
 *  - Going quiet   : active account, shipped before, but no shipment in the last 60 days.
 */

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ClientAnalytics
{
    public const QUIET_DAYS = 60;

    public function summary(string $from, string $to, int $clientId = 0, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $start = CarbonImmutable::parse($from)->toDateString();
        $end = CarbonImmutable::parse($to)->toDateString();
        $days = CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;
        $prevEnd = CarbonImmutable::parse($start)->subDay()->toDateString();
        $prevStart = CarbonImmutable::parse($prevEnd)->subDays($days - 1)->toDateString();
        $todayStr = $today->toDateString();
        $in = fn (?string $d, string $a, string $b) => $d !== null && $d >= $a && $d <= $b;

        $clients = DB::table('clients')->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->get(['client_id', 'client_name', 'status', 'identity_verified_at'])->keyBy('client_id');
        $shipments = DB::table('shipments')->whereNull('archived_at')->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->select('shipment_id', 'client_id')->selectRaw('DATE(created_at) AS created_date')->get();
        $bills = $this->bills($clientId);
        $payments = DB::table('payments as p')->join('billings as b', 'b.billing_id', '=', 'p.billing_id')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')
            ->whereNull('s.archived_at')->where('p.verification_status', 'verified')->when($clientId, fn ($q) => $q->where('b.client_id', $clientId))
            ->select('b.client_id', 'p.amount')->selectRaw('DATE(p.payment_date) AS payment_date, DATE(b.billing_date) AS billing_date')->get();

        $firstShipment = $shipments->groupBy('client_id')->map(fn ($rows) => $rows->min('created_date'));
        $lastShipment = $shipments->groupBy('client_id')->map(fn ($rows) => $rows->max('created_date'));
        $periodShip = $shipments->filter(fn ($s) => $in($s->created_date, $start, $end))->countBy('client_id');
        $prevShip = $shipments->filter(fn ($s) => $in($s->created_date, $prevStart, $prevEnd))->countBy('client_id');
        $periodBills = $bills->filter(fn ($b) => $in($b->billing_date, $start, $end));

        // One scorecard row per client that shipped or was billed in the period, or still owes money
        $rows = [];
        $billsBy = $bills->groupBy('client_id');
        $periodBillsBy = $periodBills->groupBy('client_id');
        $paidBy = $payments->filter(fn ($p) => $in($p->payment_date, $start, $end))->groupBy('client_id');
        $none = collect();
        foreach ($clients as $id => $client) {
            $myBills = $billsBy[$id] ?? $none;
            $billedNow = $periodBillsBy[$id] ?? $none;
            $paidNow = $paidBy[$id] ?? $none;
            $open = $myBills->filter(fn ($b) => $b->balance > 0.004);
            $overdue = $open->filter(fn ($b) => $b->due_date && $b->due_date < $todayStr);
            $payDays = $paidNow->filter(fn ($p) => $p->billing_date)
                ->map(fn ($p) => max(0, $this->days($p->billing_date, $p->payment_date)));
            $row = [
                'client_id' => $id,
                'client' => $client->client_name,
                'status' => $client->status,
                'verified' => $client->identity_verified_at !== null,
                'shipments' => (int) ($periodShip[$id] ?? 0),
                'shipments_prev' => (int) ($prevShip[$id] ?? 0),
                'billed' => (float) $billedNow->sum('total_amount'),
                'revenue' => (float) $billedNow->sum('total_amount') - (float) $billedNow->sum('pass_through'),
                'collected' => (float) $paidNow->sum('amount'),
                'outstanding' => (float) $open->sum('balance'),
                'overdue' => (float) $overdue->sum('balance'),
                'pay_days' => $payDays->isEmpty() ? null : round($payDays->avg(), 1),
                'first_shipment' => $firstShipment[$id] ?? null,
                'last_shipment' => $lastShipment[$id] ?? null,
            ];
            $row['days_since'] = $row['last_shipment'] ? $this->days($row['last_shipment'], $todayStr) : null;
            if ($row['shipments'] || $row['billed'] || $row['outstanding'] > 0) {
                $rows[] = $row;
            }
            $all[$id] = $row;
        }
        $all ??= [];
        $scorecard = collect($rows)->sortByDesc('revenue')->values();

        $active = collect($all)->filter(fn ($r) => $r['shipments'] > 0);
        $activePrev = collect($all)->filter(fn ($r) => $r['shipments_prev'] > 0);
        $new = $active->filter(fn ($r) => $in($r['first_shipment'], $start, $end));
        $newPrev = collect($all)->filter(fn ($r) => $in($r['first_shipment'], $prevStart, $prevEnd));
        $revenue = (float) $scorecard->sum('revenue');
        $top5 = (float) $scorecard->take(5)->sum('revenue');
        $quiet = collect($all)->filter(fn ($r) => $r['status'] === 'active' && $r['days_since'] !== null && $r['days_since'] > self::QUIET_DAYS)
            ->sortBy('days_since')->values();

        return [
            'period' => ['from' => $start, 'to' => $end, 'prev_from' => $prevStart, 'prev_to' => $prevEnd, 'today' => $todayStr],
            'kpis' => [
                'active' => $active->count(), 'active_prev' => $activePrev->count(),
                'new' => $new->count(), 'new_prev' => $newPrev->count(),
                'repeat_rate' => $active->isEmpty() ? null : round($active->filter(fn ($r) => $r['shipments'] >= 2)->count() / $active->count() * 100, 1),
                'revenue_per_client' => $active->isEmpty() ? null : round($revenue / max(1, $scorecard->filter(fn ($r) => $r['revenue'] > 0)->count()), 2),
                'top5_share' => $revenue > 0 ? round($top5 / $revenue * 100, 1) : null,
                'with_overdue' => collect($all)->filter(fn ($r) => $r['overdue'] > 0)->count(),
                'quiet' => $quiet->count(),
                'unverified' => collect($all)->filter(fn ($r) => $r['status'] === 'active' && ! $r['verified'])->count(),
                'accounts' => count($all),
            ],
            'scorecard' => $scorecard->take(15)->all(),
            'concentration' => $scorecard->filter(fn ($r) => $r['revenue'] > 0)->take(10)->map(fn ($r) => [
                'client' => $r['client'], 'revenue' => $r['revenue'], 'share' => $revenue > 0 ? round($r['revenue'] / $revenue * 100, 1) : 0,
            ])->values()->all(),
            'revenue_total' => $revenue,
            'trend' => $this->trend($shipments, $firstShipment, $end),
            'new_list' => $new->sortByDesc('shipments')->take(8)->values()->all(),
            'quiet_list' => $quiet->take(10)->all(),
            'slow_payers' => collect($all)->filter(fn ($r) => $r['overdue'] > 0)->sortByDesc('overdue')->take(8)->values()->all(),
        ];
    }

    private function days(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to), false);
    }

    private function bills(int $clientId): Collection
    {
        $paid = DB::table('payments')->where('verification_status', 'verified')->groupBy('billing_id')->select('billing_id')->selectRaw('SUM(amount) AS paid');
        $bills = DB::table('billings as b')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')->leftJoinSub($paid, 'p', 'p.billing_id', '=', 'b.billing_id')
            ->whereNull('s.archived_at')->when($clientId, fn ($q) => $q->where('b.client_id', $clientId))
            ->select('b.billing_id', 'b.client_id', 'b.total_amount', 'p.paid')->selectRaw('DATE(b.billing_date) AS billing_date, DATE(b.due_date) AS due_date')->get();

        // Duties and taxes per bill (passed on to Customs, not revenue)
        $passThrough = [];
        foreach (array_chunk($bills->pluck('billing_id')->all(), 900) as $chunk) {
            DB::table('billing_items')->whereIn('billing_id', $chunk)->get(['billing_id', 'charge_type', 'amount'])
                ->filter(fn ($i) => in_array(strtolower(trim((string) $i->charge_type)), BillingAnalytics::PASS_THROUGH, true))
                ->each(function ($i) use (&$passThrough): void {
                    $passThrough[$i->billing_id] = ($passThrough[$i->billing_id] ?? 0) + (float) $i->amount;
                });
        }

        return $bills->each(function ($b) use ($passThrough): void {
            $b->total_amount = (float) $b->total_amount;
            $b->balance = round($b->total_amount - (float) ($b->paid ?? 0), 2);
            $b->pass_through = $passThrough[$b->billing_id] ?? 0.0;
        });
    }

    /** Active and new clients per month, 12 months up to the period's end */
    private function trend(Collection $shipments, Collection $firstShipment, string $end): array
    {
        $months = [];
        $last = CarbonImmutable::parse($end)->startOfMonth();
        for ($i = 11; $i >= 0; $i--) {
            $months[$last->subMonths($i)->format('Y-m')] = ['active' => [], 'new' => 0];
        }
        foreach ($shipments as $s) {
            $key = substr((string) $s->created_date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]['active'][$s->client_id] = true;
            }
        }
        foreach ($firstShipment as $date) {
            $key = substr((string) $date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]['new']++;
            }
        }

        return collect($months)->map(fn ($v, $month) => ['month' => $month, 'active' => count($v['active']), 'new' => $v['new']])->values()->all();
    }
}

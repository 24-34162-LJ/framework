<?php

/*
 * FILE PURPOSE
 * File   : app/Services/BillingAnalytics.php
 * Feature: Reports - Billing & Payments
 * Purpose: The receivables figures a business reads: billed and collected (with the previous period),
 *          collection rate, overdue and aging, DSO, days to pay and to verify, 12-month trend,
 *          revenue by charge type, top clients, payment methods and pipeline, and unbilled work.
 *
 * Definitions (all amounts in PHP, archived shipments left out):
 *  - Billed      : bill totals with a bill date in the period.
 *  - Collected   : verified payments with a payment date in the period (cash received).
 *  - Collection rate: verified payments on the period's bills / those bills' total.
 *  - Outstanding / Overdue / Aging: open balances as of today; overdue = past the due date.
 *  - DSO         : outstanding today / billed in the last 90 days x 90 (standard "countback" days).
 *  - Unbilled    : shipments released or delivered with no bill yet.
 *  - Service revenue: billed less pass-through charges (duties and taxes paid to Customs for the client),
 *    which are not the company's income.
 */

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BillingAnalytics
{
    public const AGING_BUCKETS = ['current' => 'Not yet due', 'd1_30' => '1–30 days', 'd31_60' => '31–60 days', 'd61_90' => '61–90 days', 'd90' => '90+ days'];

    private const DONE_STAGES = ['Released/cleared', 'Trucking', 'Delivered'];

    /** Charges collected for someone else (government duties and taxes): billed, but not revenue */
    public const PASS_THROUGH = ['duties and taxes'];

    public function summary(string $from, string $to, int $clientId = 0, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $days = $start->diffInDays($end) + 1;
        $prevEnd = $start->subDay();
        $prevStart = $prevEnd->subDays($days - 1);

        // Every live bill with its verified-paid amount (one query; the figures below are worked out from it)
        $bills = $this->bills($clientId);
        $payments = $this->payments($clientId);

        $inPeriod = fn (Collection $rows, string $field, CarbonImmutable $a, CarbonImmutable $b) => $rows->filter(
            fn ($row) => $row->{$field} !== null && $row->{$field} >= $a->toDateString() && $row->{$field} <= $b->toDateString());

        $periodBills = $inPeriod($bills, 'billing_date', $start, $end);
        $prevBills = $inPeriod($bills, 'billing_date', $prevStart, $prevEnd);
        $verified = $payments->where('verification_status', 'verified');
        $periodPaid = $inPeriod($verified, 'payment_date', $start, $end);
        $prevPaid = $inPeriod($verified, 'payment_date', $prevStart, $prevEnd);

        $billed = (float) $periodBills->sum('total_amount');
        $passThrough = $this->passThrough($periodBills->pluck('billing_id')->all());
        $passThroughPrev = $this->passThrough($prevBills->pluck('billing_id')->all());
        $collected = (float) $periodPaid->sum('amount');
        $paidOnPeriodBills = (float) $periodBills->sum('paid');

        // Open balances as of today, by how late they are
        $open = $bills->filter(fn ($bill) => $bill->balance > 0.004);
        $aging = array_fill_keys(array_keys(self::AGING_BUCKETS), ['amount' => 0.0, 'count' => 0]);
        foreach ($open as $bill) {
            $late = $bill->due_date ? CarbonImmutable::parse($bill->due_date)->diffInDays($today, false) : 0;
            $key = $late <= 0 ? 'current' : ($late <= 30 ? 'd1_30' : ($late <= 60 ? 'd31_60' : ($late <= 90 ? 'd61_90' : 'd90')));
            $aging[$key]['amount'] += $bill->balance;
            $aging[$key]['count']++;
            $bill->days_late = max(0, (int) $late);
        }
        $outstanding = (float) $open->sum('balance');
        $overdue = $outstanding - $aging['current']['amount'];

        $billed90 = (float) $inPeriod($bills, 'billing_date', $today->subDays(89), $today)->sum('total_amount');

        // How long clients take to pay (bill date to payment date), and how long staff take to verify
        $daysToPay = $periodPaid->map(fn ($p) => $p->billing_date ? max(0, CarbonImmutable::parse($p->billing_date)->diffInDays(CarbonImmutable::parse($p->payment_date), false)) : null)->filter(fn ($d) => $d !== null);
        $daysToVerify = $periodPaid->filter(fn ($p) => $p->verified_at)->map(fn ($p) => max(0, CarbonImmutable::parse($p->payment_date)->startOfDay()->diffInDays(CarbonImmutable::parse($p->verified_at)->startOfDay(), false)));

        return [
            'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'prev_from' => $prevStart->toDateString(), 'prev_to' => $prevEnd->toDateString(), 'today' => $today->toDateString()],
            'kpis' => [
                'billed' => $billed,
                'billed_prev' => (float) $prevBills->sum('total_amount'),
                'bills' => $periodBills->count(),
                'service_revenue' => $billed - $passThrough,
                'service_revenue_prev' => (float) $prevBills->sum('total_amount') - $passThroughPrev,
                'pass_through' => $passThrough,
                'collected' => $collected,
                'collected_prev' => (float) $prevPaid->sum('amount'),
                'collection_rate' => $billed > 0 ? round($paidOnPeriodBills / $billed * 100, 1) : null,
                'outstanding' => $outstanding,
                'open_bills' => $open->count(),
                'overdue' => $overdue,
                'overdue_bills' => $open->count() - $aging['current']['count'],
                'overdue_share' => $outstanding > 0 ? round($overdue / $outstanding * 100, 1) : 0.0,
                'dso' => $billed90 > 0 ? (int) round($outstanding / $billed90 * 90) : null,
                'avg_days_to_pay' => $daysToPay->isNotEmpty() ? round($daysToPay->avg(), 1) : null,
                'avg_days_to_verify' => $daysToVerify->isNotEmpty() ? round($daysToVerify->avg(), 1) : null,
            ],
            'aging' => $aging,
            'trend' => $this->trend($bills, $verified, $end),
            'charge_types' => $this->chargeTypes($periodBills->pluck('billing_id')->all()),
            'top_billed' => $periodBills->groupBy('client_name')->map(fn ($rows, $name) => ['client' => $name, 'amount' => (float) $rows->sum('total_amount'), 'bills' => $rows->count()])
                ->sortByDesc('amount')->take(5)->values()->all(),
            'top_overdue' => $open->filter(fn ($bill) => $bill->days_late > 0)->groupBy('client_name')
                ->map(fn ($rows, $name) => ['client' => $name, 'amount' => (float) $rows->sum('balance'), 'bills' => $rows->count(), 'oldest' => (int) $rows->max('days_late')])
                ->sortByDesc('amount')->take(5)->values()->all(),
            'methods' => $periodPaid->groupBy(fn ($p) => $p->payment_method ?: 'Not set')->map(fn ($rows, $method) => ['method' => $method, 'amount' => (float) $rows->sum('amount'), 'count' => $rows->count()])
                ->sortByDesc('amount')->values()->all(),
            'pipeline' => collect(['pending', 'verified', 'rejected'])->mapWithKeys(function ($status) use ($payments, $inPeriod, $start, $end) {
                $rows = $inPeriod($payments->where('verification_status', $status), 'payment_date', $start, $end);

                return [$status => ['amount' => (float) $rows->sum('amount'), 'count' => $rows->count()]];
            })->all(),
            'overdue_list' => $open->filter(fn ($bill) => $bill->days_late > 0)->sortByDesc('days_late')->take(8)->values()->all(),
            'due_soon' => $open->filter(fn ($bill) => $bill->due_date && $bill->due_date >= $today->toDateString() && $bill->due_date <= $today->addDays(7)->toDateString())
                ->sortBy('due_date')->take(8)->values()->all(),
            'unbilled' => $this->unbilled($clientId),
        ];
    }

    private function bills(int $clientId): Collection
    {
        $paid = DB::table('payments')->where('verification_status', 'verified')->groupBy('billing_id')->select('billing_id')->selectRaw('SUM(amount) AS paid');

        return DB::table('billings as b')
            ->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')
            ->join('clients as c', 'c.client_id', '=', 'b.client_id')
            ->leftJoinSub($paid, 'p', 'p.billing_id', '=', 'b.billing_id')
            ->whereNull('s.archived_at')
            ->when($clientId, fn ($query) => $query->where('b.client_id', $clientId))
            ->select('b.billing_id', 'b.billing_no', 'b.client_id', 'c.client_name', 's.reference_no', 'b.total_amount', 'p.paid')
            ->selectRaw('DATE(b.billing_date) AS billing_date, DATE(b.due_date) AS due_date')
            ->get()
            ->each(function ($bill): void {
                $bill->total_amount = (float) $bill->total_amount;
                $bill->paid = (float) ($bill->paid ?? 0);
                $bill->balance = round($bill->total_amount - $bill->paid, 2);
                $bill->days_late = 0;
            });
    }

    private function payments(int $clientId): Collection
    {
        return DB::table('payments as p')
            ->join('billings as b', 'b.billing_id', '=', 'p.billing_id')
            ->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')
            ->whereNull('s.archived_at')
            ->when($clientId, fn ($query) => $query->where('b.client_id', $clientId))
            ->select('p.payment_id', 'p.amount', 'p.payment_method', 'p.verification_status', 'p.verified_at')
            ->selectRaw('DATE(p.payment_date) AS payment_date, DATE(b.billing_date) AS billing_date')
            ->get()
            ->each(fn ($payment) => $payment->amount = (float) $payment->amount);
    }

    /** Billed and collected for each of the 12 months up to the period's end */
    private function trend(Collection $bills, Collection $verified, CarbonImmutable $end): array
    {
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[$end->startOfMonth()->subMonths($i)->format('Y-m')] = ['billed' => 0.0, 'collected' => 0.0];
        }
        foreach ($bills as $bill) {
            $key = substr((string) $bill->billing_date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]['billed'] += $bill->total_amount;
            }
        }
        foreach ($verified as $payment) {
            $key = substr((string) $payment->payment_date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]['collected'] += $payment->amount;
            }
        }

        return collect($months)->map(fn ($v, $month) => ['month' => $month] + $v)->values()->all();
    }

    private function items(array $billingIds): Collection
    {
        return collect(array_chunk($billingIds, 900))
            ->flatMap(fn ($chunk) => DB::table('billing_items')->whereIn('billing_id', $chunk)->get(['charge_type', 'amount']));
    }

    private function passThrough(array $billingIds): float
    {
        return (float) $this->items($billingIds)
            ->filter(fn ($item) => in_array(strtolower(trim((string) $item->charge_type)), self::PASS_THROUGH, true))
            ->sum('amount');
    }

    private function chargeTypes(array $billingIds): array
    {
        if ($billingIds === []) {
            return [];
        }

        return $this->items($billingIds)
            ->groupBy(fn ($item) => trim((string) $item->charge_type) ?: 'Other')
            ->map(fn ($items, $type) => ['type' => $type, 'amount' => (float) $items->sum('amount'), 'pass_through' => in_array(strtolower($type), self::PASS_THROUGH, true)])
            ->sortByDesc('amount')->values()->all();
    }

    private function unbilled(int $clientId): array
    {
        $rows = DB::table('shipments as s')
            ->join('clients as c', 'c.client_id', '=', 's.client_id')
            ->whereNull('s.archived_at')
            ->whereIn('s.current_status', self::DONE_STAGES)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('billings as b')->whereColumn('b.shipment_id', 's.shipment_id'))
            ->when($clientId, fn ($query) => $query->where('s.client_id', $clientId))
            ->orderBy('s.created_at')
            ->get(['s.shipment_id', 's.reference_no', 's.current_status', 'c.client_name']);

        return ['count' => $rows->count(), 'list' => $rows->take(8)->values()->all()];
    }
}

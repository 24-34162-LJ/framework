<?php

/*
 * FILE PURPOSE
 * File   : app/Services/TransactionAnalytics.php
 * Feature: Reports - Transactions
 * Purpose: Job close-out figures. A transaction is the whole job (shipment + billing) from pending to
 *          completed. Shows opened and completed (vs the previous period), turnaround, cancellation
 *          rate, open backlog by age, close-out issues (delivered but not closed, completed but unpaid,
 *          no bill), job value, corrections and cancellations, and work per staff member.
 *
 * Definitions (archived shipments left out; amounts in PHP):
 *  - Opened / Completed: created / completed in the period.   Turnaround = created -> completed (days).
 *  - Cancellation rate: jobs opened in the period that are now cancelled.
 *  - Backlog (today): pending or ongoing jobs, by days since opened.
 *  - Job value: the shipment's bills (a shipment can be billed in parts).
 */

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransactionAnalytics
{
    public const BACKLOG_BUCKETS = ['d0_7' => '0–7 days', 'd8_14' => '8–14 days', 'd15_30' => '15–30 days', 'd30' => '30+ days'];

    public const TURNAROUND_BUCKETS = ['d0_7' => '7 days or less', 'd8_14' => '8–14 days', 'd15_30' => '15–30 days', 'd30' => 'Over 30 days'];

    private const OPEN = ['pending', 'ongoing'];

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

        $jobs = $this->jobs($clientId);
        $opened = $jobs->filter(fn ($j) => $in($j->created_date, $start, $end));
        $openedPrev = $jobs->filter(fn ($j) => $in($j->created_date, $prevStart, $prevEnd));
        $completed = $jobs->filter(fn ($j) => $j->status === 'completed' && $in($j->completed_date, $start, $end));
        $completedPrev = $jobs->filter(fn ($j) => $j->status === 'completed' && $in($j->completed_date, $prevStart, $prevEnd));
        $turnaround = fn (Collection $rows) => $rows->map(fn ($j) => max(0, $this->days($j->created_date, $j->completed_date)));
        $ta = $turnaround($completed);
        $taPrev = $turnaround($completedPrev);

        $open = $jobs->filter(fn ($j) => in_array($j->status, self::OPEN, true))->each(fn ($j) => $j->age = $this->days($j->created_date, $todayStr));
        $backlog = array_fill_keys(array_keys(self::BACKLOG_BUCKETS), ['count' => 0, 'value' => 0.0]);
        foreach ($open as $j) {
            $key = $this->bucket($j->age);
            $backlog[$key]['count']++;
            $backlog[$key]['value'] += $j->billed;
        }
        $taBuckets = array_fill_keys(array_keys(self::TURNAROUND_BUCKETS), 0);
        foreach ($ta as $d) {
            $taBuckets[$this->bucket($d)]++;
        }

        // Close-out issues (today)
        $notClosed = $open->filter(fn ($j) => $j->shipment_status === 'Delivered')->sortBy('created_date')->values();
        $unpaid = $jobs->filter(fn ($j) => $j->status === 'completed' && $j->balance > 0.004)->sortByDesc('balance')->values();
        $noBill = $jobs->filter(fn ($j) => $j->status !== 'cancelled' && $j->bills === 0)->sortBy('created_date')->values();

        $cancelledNow = $opened->where('status', 'cancelled');

        return [
            'period' => ['from' => $start, 'to' => $end, 'prev_from' => $prevStart, 'prev_to' => $prevEnd, 'today' => $todayStr],
            'kpis' => [
                'opened' => $opened->count(), 'opened_prev' => $openedPrev->count(),
                'completed' => $completed->count(), 'completed_prev' => $completedPrev->count(),
                'turnaround' => $ta->isEmpty() ? null : round($ta->avg(), 1),
                'turnaround_prev' => $taPrev->isEmpty() ? null : round($taPrev->avg(), 1),
                'turnaround_median' => $ta->isEmpty() ? null : (float) $ta->median(),
                'cancel_rate' => $opened->isEmpty() ? null : round($cancelledNow->count() / $opened->count() * 100, 1),
                'cancelled' => $cancelledNow->count(),
                'backlog' => $open->count(),
                'backlog_value' => (float) $open->sum('billed'),
                'backlog_old' => $backlog['d30']['count'],
                'issues' => $notClosed->count() + $unpaid->count() + $noBill->count(),
                'avg_value' => $completed->isEmpty() ? null : round((float) $completed->avg('billed'), 2),
                'completed_value' => (float) $completed->sum('billed'),
            ],
            'backlog' => $backlog,
            'turnaround' => $taBuckets,
            'trend' => $this->trend($jobs, $end),
            'oldest' => $open->sortByDesc('age')->take(8)->values()->all(),
            'issues' => [
                'not_closed' => ['count' => $notClosed->count(), 'list' => $notClosed->all()],
                'unpaid' => ['count' => $unpaid->count(), 'amount' => (float) $unpaid->sum('balance'), 'list' => $unpaid->all()],
                'no_bill' => ['count' => $noBill->count(), 'list' => $noBill->all()],
            ],
            'staff' => $this->staff($jobs, $open, $completed),
            'corrections' => $this->corrections($start, $end, $clientId),
        ];
    }

    private function days(?string $from, ?string $to): int
    {
        return ($from && $to) ? (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to), false) : 0;
    }

    private function bucket(int $days): string
    {
        return $days <= 7 ? 'd0_7' : ($days <= 14 ? 'd8_14' : ($days <= 30 ? 'd15_30' : 'd30'));
    }

    private function jobs(int $clientId): Collection
    {
        // Bills and verified payments summed per shipment in PHP (a joined grouped subquery is slow on MySQL)
        $paid = DB::table('payments')->where('verification_status', 'verified')->groupBy('billing_id')->selectRaw('billing_id, SUM(amount) AS paid')->pluck('paid', 'billing_id');
        $bills = [];
        foreach (DB::table('billings')->when($clientId, fn ($q) => $q->where('client_id', $clientId))->get(['billing_id', 'shipment_id', 'total_amount']) as $b) {
            $row = &$bills[$b->shipment_id];
            $row ??= ['bills' => 0, 'billed' => 0.0, 'balance' => 0.0];
            $row['bills']++;
            $row['billed'] += (float) $b->total_amount;
            $row['balance'] += (float) $b->total_amount - (float) ($paid[$b->billing_id] ?? 0);
            unset($row);
        }

        return DB::table('transactions as t')
            ->join('shipments as s', 's.shipment_id', '=', 't.shipment_id')
            ->join('clients as c', 'c.client_id', '=', 't.client_id')
            ->leftJoin('users as u', 'u.user_id', '=', 's.assigned_staff_id')
            ->whereNull('s.archived_at')
            ->when($clientId, fn ($q) => $q->where('t.client_id', $clientId))
            ->select('t.transaction_id', 't.status', 't.shipment_id', 's.reference_no', 's.current_status as shipment_status', 's.assigned_staff_id', 'u.full_name as staff_name', 'c.client_name')
            ->selectRaw('DATE(t.created_at) AS created_date, DATE(t.completed_at) AS completed_date')
            ->get()
            ->each(function ($j) use ($bills): void {
                $b = $bills[$j->shipment_id] ?? ['bills' => 0, 'billed' => 0.0, 'balance' => 0.0];
                $j->bills = $b['bills'];
                $j->billed = $b['billed'];
                $j->balance = round($b['balance'], 2);
                $j->age = 0;
            });
    }

    /** Opened and completed per month, 12 months up to the period's end */
    private function trend(Collection $jobs, string $end): array
    {
        $months = [];
        $last = CarbonImmutable::parse($end)->startOfMonth();
        for ($i = 11; $i >= 0; $i--) {
            $months[$last->subMonths($i)->format('Y-m')] = ['opened' => 0, 'completed' => 0];
        }
        foreach ($jobs as $j) {
            if (isset($months[substr((string) $j->created_date, 0, 7)])) {
                $months[substr((string) $j->created_date, 0, 7)]['opened']++;
            }
            if ($j->status === 'completed' && $j->completed_date && isset($months[substr($j->completed_date, 0, 7)])) {
                $months[substr($j->completed_date, 0, 7)]['completed']++;
            }
        }

        return collect($months)->map(fn ($v, $month) => ['month' => $month] + $v)->values()->all();
    }

    private function staff(Collection $jobs, Collection $open, Collection $completed): array
    {
        return $jobs->filter(fn ($j) => $j->assigned_staff_id)->groupBy('assigned_staff_id')->map(function ($rows, $id) use ($open, $completed) {
            $done = $completed->where('assigned_staff_id', $id);
            $ta = $done->map(fn ($j) => max(0, $this->days($j->created_date, $j->completed_date)));

            return [
                'staff' => $rows->first()->staff_name ?: 'Unknown',
                'open' => $open->where('assigned_staff_id', $id)->count(),
                'old' => $open->where('assigned_staff_id', $id)->filter(fn ($j) => $j->age > 30)->count(),
                'completed' => $done->count(),
                'turnaround' => $ta->isEmpty() ? null : round($ta->avg(), 1),
            ];
        })->filter(fn ($r) => $r['open'] || $r['completed'])->sortByDesc('open')->values()->all();
    }

    /** Authorized corrections and stage corrections in the period, newest first */
    private function corrections(string $start, string $end, int $clientId): array
    {
        return DB::table('transaction_history as h')
            ->join('transactions as t', 't.transaction_id', '=', 'h.transaction_id')
            ->join('shipments as s', 's.shipment_id', '=', 't.shipment_id')
            ->leftJoin('users as u', 'u.user_id', '=', 'h.performed_by')
            ->whereNull('s.archived_at')
            ->where(fn ($q) => $q->where('h.event_type', 'Authorized correction')->orWhere('h.description', 'like', '%corrected%'))
            ->whereDate('h.created_at', '>=', $start)->whereDate('h.created_at', '<=', $end)
            ->when($clientId, fn ($q) => $q->where('t.client_id', $clientId))
            ->orderByDesc('h.created_at')->limit(10)
            ->get(['h.created_at', 'h.event_type', 'h.description', 'u.full_name as by_name', 's.reference_no', 't.shipment_id'])
            ->all();
    }
}

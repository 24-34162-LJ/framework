<?php

/*
 * FILE PURPOSE
 * File   : app/Services/ShipmentAnalytics.php
 * Feature: Reports - Shipments
 * Purpose: The operations figures a customs broker / forwarder reads: shipments opened, cleared and
 *          delivered (with the previous period), on-time delivery, clearance time, days per stage,
 *          examination lanes, free-time (demurrage/storage) risk, late and stuck shipments, volume mix,
 *          cargo volume, top clients and staff workload.
 *
 * Definitions (archived shipments left out; cancelled ones left out of open work and rates):
 *  - Opened     : created in the period.
 *  - Cleared    : customs clearance date in the period.   Clearance time = arrival -> clearance (days).
 *  - Delivered  : first "Delivered" status update in the period. On time = delivered on/before the delivery due date.
 *  - Stage days : time from reaching one stage to reaching the next, for shipments delivered in the period.
 *  - Free-time risk (today): not released yet and the first free day is past or within 3 days
 *    (after it, storage and demurrage charges start).
 *  - Late (today): not delivered and past the delivery due date. No arrival: ETA passed, no arrival date.
 */

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ShipmentAnalytics
{
    /** Normal order of work; used for the days-per-stage chart */
    public const FLOW = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'Released/cleared', 'Trucking', 'Delivered'];

    /** Not released by Customs yet */
    public const BEFORE_RELEASE = ['Documents received', 'Declaration filed', 'Assessment', 'Duties paid', 'Examination', 'On Hold'];

    public const LANES = ['green' => 'Green', 'yellow' => 'Yellow', 'orange' => 'Orange', 'red' => 'Red'];

    private const CLOSED = ['Delivered', 'Cancelled'];

    public function summary(string $from, string $to, int $clientId = 0, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $start = CarbonImmutable::parse($from)->toDateString();
        $end = CarbonImmutable::parse($to)->toDateString();
        $days = CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;
        $prevEnd = CarbonImmutable::parse($start)->subDay()->toDateString();
        $prevStart = CarbonImmutable::parse($prevEnd)->subDays($days - 1)->toDateString();
        $todayStr = $today->toDateString();

        $shipments = $this->shipments($clientId);
        $reached = $this->stageDates($shipments->pluck('shipment_id')->all());
        foreach ($shipments as $s) {
            $s->stages = $reached[$s->shipment_id] ?? [];
            $s->delivered_date = isset($s->stages['Delivered']) ? substr($s->stages['Delivered'], 0, 10) : null;
            $s->on_hold_since = isset($s->stages['On Hold']) ? substr($s->stages['On Hold'], 0, 10) : null;
        }

        $between = fn (?string $d, string $a, string $b) => $d !== null && $d >= $a && $d <= $b;
        $opened = $shipments->filter(fn ($s) => $between($s->created_date, $start, $end));
        $openedPrev = $shipments->filter(fn ($s) => $between($s->created_date, $prevStart, $prevEnd));
        $cleared = $shipments->filter(fn ($s) => $between($s->clearance_date, $start, $end));
        $clearedPrev = $shipments->filter(fn ($s) => $between($s->clearance_date, $prevStart, $prevEnd));
        $delivered = $shipments->filter(fn ($s) => $between($s->delivered_date, $start, $end));
        $deliveredPrev = $shipments->filter(fn ($s) => $between($s->delivered_date, $prevStart, $prevEnd));

        $clearDays = fn (Collection $rows) => $rows->filter(fn ($s) => $s->arrival_date)
            ->map(fn ($s) => max(0, $this->days($s->arrival_date, $s->clearance_date)));
        $onTime = fn (Collection $rows) => $rows->filter(fn ($s) => $s->delivery_due_date);
        $onTimeRate = function (Collection $rows) use ($onTime): ?float {
            $withDue = $onTime($rows);

            return $withDue->isEmpty() ? null : round($withDue->filter(fn ($s) => $s->delivered_date <= $s->delivery_due_date)->count() / $withDue->count() * 100, 1);
        };

        // Today's open work
        $open = $shipments->reject(fn ($s) => in_array($s->current_status, self::CLOSED, true));
        $onHold = $open->where('current_status', 'On Hold')->each(fn ($s) => $s->hold_days = $s->on_hold_since ? $this->days($s->on_hold_since, $todayStr) : null);
        $freeTime = $open->filter(fn ($s) => in_array($s->current_status, self::BEFORE_RELEASE, true) && $s->first_free_day && $s->first_free_day <= $today->addDays(3)->toDateString())
            ->each(fn ($s) => $s->free_days_left = $this->days($todayStr, $s->first_free_day))
            ->sortBy('free_days_left')->values();
        $late = $open->filter(fn ($s) => $s->delivery_due_date && $s->delivery_due_date < $todayStr)
            ->each(fn ($s) => $s->days_late = $this->days($s->delivery_due_date, $todayStr))
            ->sortByDesc('days_late')->values();
        $noArrival = $open->filter(fn ($s) => ! $s->arrival_date && $s->eta_date && $s->eta_date < $todayStr)
            ->each(fn ($s) => $s->days_past_eta = $this->days($s->eta_date, $todayStr))
            ->sortByDesc('days_past_eta')->values();

        $clearedDays = $clearDays($cleared);
        $clearedDaysPrev = $clearDays($clearedPrev);

        return [
            'period' => ['from' => $start, 'to' => $end, 'prev_from' => $prevStart, 'prev_to' => $prevEnd, 'today' => $todayStr],
            'kpis' => [
                'opened' => $opened->count(), 'opened_prev' => $openedPrev->count(),
                'cleared' => $cleared->count(), 'cleared_prev' => $clearedPrev->count(),
                'delivered' => $delivered->count(), 'delivered_prev' => $deliveredPrev->count(),
                'on_time' => $onTimeRate($delivered), 'on_time_prev' => $onTimeRate($deliveredPrev),
                'clearance_days' => $clearedDays->isEmpty() ? null : round($clearedDays->avg(), 1),
                'clearance_days_prev' => $clearedDaysPrev->isEmpty() ? null : round($clearedDaysPrev->avg(), 1),
                'open' => $open->count(),
                'on_hold' => $onHold->count(),
                'free_time_risk' => $freeTime->count(),
                'free_time_past' => $freeTime->filter(fn ($s) => $s->free_days_left < 0)->count(),
                'late' => $late->count(),
            ],
            'stages' => $this->stageDays($delivered),
            'lanes' => $this->lanes($cleared),
            'trend' => $this->trend($shipments, $end),
            'mix' => [
                'type' => $opened->countBy(fn ($s) => ucfirst($s->transaction_type ?: 'Not set'))->sortDesc()->all(),
                'mode' => $opened->countBy(fn ($s) => ucfirst($s->mode ?: 'Not set'))->sortDesc()->all(),
                'ports' => $opened->countBy(fn ($s) => trim((string) $s->port_of_discharge) ?: 'Not set')->sortDesc()->take(5)->all(),
            ],
            'volume' => [
                'cbm' => round((float) $opened->sum('measurement_cbm'), 2),
                'weight' => round((float) $opened->sum('total_gross_weight'), 2),
                'packages' => (int) $opened->sum('total_packages'),
            ],
            'top_clients' => $opened->groupBy('client_name')->map(fn ($rows, $name) => [
                'client' => $name, 'shipments' => $rows->count(), 'cbm' => round((float) $rows->sum('measurement_cbm'), 2),
            ])->sortByDesc('shipments')->take(6)->values()->all(),
            'staff' => $this->staff($open, $delivered),
            'free_time' => $freeTime->take(10)->all(),
            'late_list' => $late->take(10)->all(),
            'no_arrival' => $noArrival->take(8)->all(),
            'on_hold_list' => $onHold->sortByDesc('hold_days')->take(8)->values()->all(),
        ];
    }

    private function days(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse(substr($from, 0, 10))->diffInDays(CarbonImmutable::parse(substr($to, 0, 10)), false);
    }

    private function shipments(int $clientId): Collection
    {
        return DB::table('shipments as s')
            ->join('clients as c', 'c.client_id', '=', 's.client_id')
            ->leftJoin('users as u', 'u.user_id', '=', 's.assigned_staff_id')
            ->leftJoin('customs_processing as cp', 'cp.shipment_id', '=', 's.shipment_id')
            ->whereNull('s.archived_at')
            ->when($clientId, fn ($query) => $query->where('s.client_id', $clientId))
            ->select('s.shipment_id', 's.reference_no', 's.client_id', 'c.client_name', 's.assigned_staff_id', 'u.full_name as staff_name',
                's.transaction_type', 's.mode', 's.port_of_discharge', 's.current_status', 's.measurement_cbm', 's.total_gross_weight', 's.total_packages', 'cp.examination_lane')
            ->selectRaw('DATE(s.created_at) AS created_date, DATE(s.eta_date) AS eta_date, DATE(s.actual_arrival_date) AS arrival_date,
                DATE(s.first_free_day) AS first_free_day, DATE(s.delivery_due_date) AS delivery_due_date, DATE(cp.clearance_date) AS clearance_date')
            ->get();
    }

    /** shipment_id => [stage => first time it was reached] */
    private function stageDates(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 900) as $chunk) {
            DB::table('shipment_status_updates')->whereIn('shipment_id', $chunk)
                ->select('shipment_id', 'stage')->selectRaw('MIN(updated_at) AS reached')
                ->groupBy('shipment_id', 'stage')->get()
                ->each(function ($row) use (&$out): void {
                    $out[$row->shipment_id][$row->stage] = (string) $row->reached;
                });
        }

        return $out;
    }

    /** Average days from each stage to the next, for shipments delivered in the period */
    private function stageDays(Collection $delivered): array
    {
        $steps = [];
        foreach ($delivered as $s) {
            $reached = array_values(array_filter(self::FLOW, fn ($stage) => isset($s->stages[$stage])));
            for ($i = 1; $i < count($reached); $i++) {
                $hours = (CarbonImmutable::parse($s->stages[$reached[$i]])->getTimestamp() - CarbonImmutable::parse($s->stages[$reached[$i - 1]])->getTimestamp()) / 3600;
                $steps[$reached[$i]][] = max(0, $hours / 24);
            }
        }
        $rows = [];
        foreach (array_slice(self::FLOW, 1) as $stage) {
            if (! empty($steps[$stage])) {
                $rows[] = ['stage' => $stage, 'days' => round(array_sum($steps[$stage]) / count($steps[$stage]), 1), 'count' => count($steps[$stage])];
            }
        }

        return $rows;
    }

    private function lanes(Collection $cleared): array
    {
        $total = max(1, $cleared->filter(fn ($s) => isset(self::LANES[$s->examination_lane]))->count());
        $rows = [];
        foreach (self::LANES as $key => $label) {
            $inLane = $cleared->where('examination_lane', $key);
            $days = $inLane->filter(fn ($s) => $s->arrival_date)->map(fn ($s) => max(0, $this->days($s->arrival_date, $s->clearance_date)));
            $rows[] = ['lane' => $key, 'label' => $label, 'count' => $inLane->count(), 'share' => round($inLane->count() / $total * 100, 1),
                'days' => $days->isEmpty() ? null : round($days->avg(), 1)];
        }

        return $rows;
    }

    /** Opened and delivered per month, 12 months up to the period's end */
    private function trend(Collection $shipments, string $end): array
    {
        $months = [];
        $last = CarbonImmutable::parse($end)->startOfMonth();
        for ($i = 11; $i >= 0; $i--) {
            $months[$last->subMonths($i)->format('Y-m')] = ['opened' => 0, 'delivered' => 0];
        }
        foreach ($shipments as $s) {
            if (isset($months[substr((string) $s->created_date, 0, 7)])) {
                $months[substr((string) $s->created_date, 0, 7)]['opened']++;
            }
            if ($s->delivered_date && isset($months[substr($s->delivered_date, 0, 7)])) {
                $months[substr($s->delivered_date, 0, 7)]['delivered']++;
            }
        }

        return collect($months)->map(fn ($v, $month) => ['month' => $month] + $v)->values()->all();
    }

    private function staff(Collection $open, Collection $delivered): array
    {
        $names = $open->pluck('staff_name', 'assigned_staff_id')->union($delivered->pluck('staff_name', 'assigned_staff_id'))->filter();
        $rows = [];
        foreach ($names as $id => $name) {
            $done = $delivered->where('assigned_staff_id', $id);
            $cycle = $done->filter(fn ($s) => isset($s->stages['Documents received']))
                ->map(fn ($s) => $this->days($s->stages['Documents received'], $s->delivered_date));
            $rows[] = [
                'staff' => $name,
                'open' => $open->where('assigned_staff_id', $id)->count(),
                'late' => $open->where('assigned_staff_id', $id)->filter(fn ($s) => isset($s->days_late))->count(),
                'delivered' => $done->count(),
                'cycle_days' => $cycle->isEmpty() ? null : round($cycle->avg(), 1),
            ];
        }
        $unassigned = $open->whereNull('assigned_staff_id')->count();
        if ($unassigned) {
            $rows[] = ['staff' => 'Not assigned', 'open' => $unassigned, 'late' => 0, 'delivered' => 0, 'cycle_days' => null];
        }

        return collect($rows)->sortByDesc('open')->values()->all();
    }
}

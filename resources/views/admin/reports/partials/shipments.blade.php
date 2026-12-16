{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/partials/shipments.blade.php
    Feature: Reports - Shipments
    Purpose: Operations report: throughput with change vs the previous period, on-time delivery,
             clearance time, days per stage, examination lanes, free-time (demurrage) risk, late and
             stuck shipments, volume mix, cargo volume, top clients and staff workload.
             Figures come from App\Services\ShipmentAnalytics.
--}}

@php
    $a = $shipmentAnalytics;
    $k = $a['kpis'];
    $p = $a['period'];
    $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y');
    $short = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j') : '—';
    // Change vs previous period. $higherIsBetter decides the colour.
    $delta = function ($now, $before, bool $higherIsBetter = true, string $unit = '%') {
        if ($now === null || $before === null) {
            return null;
        }
        if ($unit === 'pts' || $unit === 'days') {
            $diff = $now - $before;
            if (abs($diff) < 0.05) {
                return ['Same as previous', 'flat'];
            }
            return [($diff > 0 ? '▲ ' : '▼ ') . number_format(abs($diff), 1) . ($unit === 'pts' ? ' pts' : ' days') . ' vs previous', ($diff > 0) === $higherIsBetter ? 'up' : 'down'];
        }
        if ($before <= 0) {
            return $now > 0 ? ['New this period', 'up'] : null;
        }
        $pct = ($now - $before) / $before * 100;
        return [($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs previous', ($pct >= 0) === $higherIsBetter ? 'up' : 'down'];
    };
    $plural = fn ($n, $word) => number_format($n) . ' ' . \Illuminate\Support\Str::plural($word, (int) $n);
    $mixTotal = fn ($rows) => max(1, array_sum($rows));
    $show = fn ($s) => route('shipments.show', $s->shipment_id);
    $slowest = collect($a['stages'])->sortByDesc('days')->first();
@endphp

<p class="bi-period">
    {{ __('Period') }} {{ $fmtDate($p['from']) }} – {{ $fmtDate($p['to']) }}, {{ __('compared with') }} {{ $fmtDate($p['prev_from']) }} – {{ $fmtDate($p['prev_to']) }}. {{ __('Open, on hold, free-time and late figures are as of today') }}, {{ $fmtDate($p['today']) }}.
</p>

{{-- Key figures --}}
<section class="bi-kpis" aria-label="{{ __('Key figures') }}">
    @foreach ([
        ['Opened', $k['opened'], $k['opened_prev'], 'New shipments in the period'],
        ['Cleared by Customs', $k['cleared'], $k['cleared_prev'], 'Clearance date in the period'],
        ['Delivered', $k['delivered'], $k['delivered_prev'], 'Reached Delivered in the period'],
    ] as [$label, $now, $before, $note])
        @php($d = $delta($now, $before))
        <article class="fcard bi-kpi">
            <span>{{ __((string) ($label)) }}</span>
            <strong>{{ number_format($now) }}</strong>
            <small>{{ $note }}</small>
            @if ($d)<em class="bi-delta {{ $d[1] }}">{{ $d[0] }}</em>@endif
        </article>
    @endforeach
    @php($d = $delta($k['on_time'], $k['on_time_prev'], true, 'pts'))
    <article class="fcard bi-kpi">
        <span>{{ __('On-time delivery') }}</span>
        <strong>{{ $k['on_time'] === null ? '—' : number_format($k['on_time'], 1) . '%' }}</strong>
        <small>{{ __('Delivered by the delivery due date') }}</small>
        @if ($d)<em class="bi-delta {{ $d[1] }}">{{ $d[0] }}</em>@endif
    </article>
    @php($d = $delta($k['clearance_days'], $k['clearance_days_prev'], false, 'days'))
    <article class="fcard bi-kpi">
        <span>{{ __('Average clearance time') }}</span>
        <strong>{{ $k['clearance_days'] === null ? '—' : number_format($k['clearance_days'], 1) . ' days' }}</strong>
        <small>{{ __('Arrival to customs release') }}</small>
        @if ($d)<em class="bi-delta {{ $d[1] }}">{{ $d[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Open shipments') }}</span>
        <strong>{{ number_format($k['open']) }}</strong>
        <small>{{ __('Not delivered or cancelled yet') }}</small>
    </article>
    <article class="fcard bi-kpi {{ $k['free_time_risk'] ? 'bi-kpi-alert' : '' }}">
        <span title="{{ __('After the first free day, the port or carrier starts charging storage and demurrage') }}">{{ __('Free-time risk') }}</span>
        <strong>{{ number_format($k['free_time_risk']) }}</strong>
        <small>{{ number_format($k['free_time_past']) }} {{ __('already past free time · not released') }}</small>
    </article>
    <article class="fcard bi-kpi {{ $k['late'] || $k['on_hold'] ? 'bi-kpi-alert' : '' }}">
        <span>{{ __('Late · on hold') }}</span>
        <strong>{{ number_format($k['late']) }} · {{ number_format($k['on_hold']) }}</strong>
        <small>{{ __('Past delivery due date · currently on hold') }}</small>
    </article>
</section>

{{-- Throughput and where time goes --}}
<div class="bi-grid bi-grid-wide">
    <section class="fcard report-chart bi-fill">
        <header><h2>{{ __('Opened vs delivered') }}</h2><p class="bi-sub">{{ __('Shipments per month, last 12 months') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="shipment-trend" aria-label="{{ __('Shipments opened and delivered per month') }}"></canvas></div>
    </section>
    <section class="fcard report-chart">
        <header>
            <h2>{{ __('Days per stage') }}</h2>
            <p class="bi-sub">{{ __('Average time to reach each stage from the one before, for shipments delivered in the period') }}</p>
        </header>
        @if (!$a['stages'])
            <p class="report-empty">{{ __('No shipments delivered in this period.') }}</p>
        @else
            <div class="report-canvas-wrap"><canvas role="img" id="shipment-stages" aria-label="{{ __('Average days spent before each stage') }}"></canvas></div>
            @if ($slowest)
                <p class="bi-note">{{ __('Slowest step:') }} <b>{{ __((string) ($slowest['stage'])) }}</b>, {{ number_format($slowest['days'], 1) }} {{ __('days on average.') }}</p>
            @endif
        @endif
    </section>
</div>

{{-- Act now: money and deadlines at risk --}}
<div class="bi-grid bi-grid-half">
    <section class="fcard">
        <header>
            <h2>{{ __('Free-time risk') }}</h2>
            <p class="bi-sub">{{ __('Not released by Customs, first free day past or within 3 days. Storage and demurrage charges start after it.') }}</p>
        </header>
        @if (!$a['free_time'])
            <p class="report-empty">{{ __('No shipment is near the end of its free time.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th>{{ __('Stage') }}</th><th class="num">{{ __('Free time') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['free_time'] as $s)
                        <tr class="{{ $s->free_days_left < 0 ? 'bi-risk' : '' }}">
                            <td><a href="{{ $show($s) }}">{{ $s->reference_no }}</a></td>
                            <td>{{ $s->client_name }}</td>
                            <td>{{ __((string) ($s->current_status)) }}</td>
                            <td class="num">{{ $s->free_days_left < 0 ? abs($s->free_days_left) . ' days past' : ($s->free_days_left === 0 ? __('Ends today') : $s->free_days_left . ' days left') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header>
            <h2>{{ __('Late shipments') }}</h2>
            <p class="bi-sub">{{ __('Not delivered and past the delivery due date') }}</p>
        </header>
        @if (!$a['late_list'])
            <p class="report-empty">{{ __('No late shipments.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th>{{ __('Stage') }}</th><th class="num">{{ __('Late') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['late_list'] as $s)
                        <tr class="{{ $s->days_late > 7 ? 'bi-risk' : '' }}">
                            <td><a href="{{ $show($s) }}">{{ $s->reference_no }}</a></td>
                            <td>{{ $s->client_name }}</td>
                            <td>{{ __((string) ($s->current_status)) }}</td>
                            <td class="num">{{ $plural($s->days_late, 'day') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

<div class="bi-grid bi-grid-half">
    <section class="fcard">
        <header><h2>{{ __('On hold') }}</h2><p class="bi-sub">{{ __('Longest first') }}</p></header>
        @if (!$a['on_hold_list'])
            <p class="report-empty">{{ __('Nothing on hold.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th class="num">{{ __('On hold') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['on_hold_list'] as $s)
                        <tr class="{{ ($s->hold_days ?? 0) > 7 ? 'bi-risk' : '' }}">
                            <td><a href="{{ $show($s) }}">{{ $s->reference_no }}</a></td>
                            <td>{{ $s->client_name }}</td>
                            <td class="num">{{ $s->hold_days === null ? '—' : $plural($s->hold_days, 'day') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('ETA passed, no arrival') }}</h2><p class="bi-sub">{{ __('Check with the carrier') }}</p></header>
        @if (!$a['no_arrival'])
            <p class="report-empty">{{ __('Every shipment past its ETA has an arrival date.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th class="num">{{ __('ETA') }}</th><th class="num">{{ __('Overdue') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['no_arrival'] as $s)
                        <tr>
                            <td><a href="{{ $show($s) }}">{{ $s->reference_no }}</a></td>
                            <td>{{ $s->client_name }}</td>
                            <td class="num">{{ $short($s->eta_date) }}</td>
                            <td class="num">{{ $plural($s->days_past_eta, 'day') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

{{-- Customs and mix --}}
<div class="bi-grid">
    <section class="fcard report-chart">
        <header><h2>{{ __('Examination lanes') }}</h2><p class="bi-sub">{{ __('Shipments cleared in the period') }}</p></header>
        @if (!array_sum(array_column($a['lanes'], 'count')))
            <p class="report-empty">{{ __('No shipments cleared in this period.') }}</p>
        @else
            <div class="report-canvas-wrap bi-canvas-small"><canvas role="img" id="shipment-lanes" aria-label="{{ __('Cleared shipments by examination lane') }}"></canvas></div>
            <table class="bi-table bi-table-compact">
                <thead><tr><th>{{ __('Lane') }}</th><th class="num">{{ __('Share') }}</th><th class="num">{{ __('Avg clearance') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['lanes'] as $lane)
                        <tr>
                            <th scope="row"><i class="bi-dot bi-lane-{{ $lane['lane'] }}"></i>{{ __((string) ($lane['label'])) }} <span class="muted">· {{ $lane['count'] }}</span></th>
                            <td class="num">{{ number_format($lane['share'], 1) }}%</td>
                            <td class="num">{{ $lane['days'] === null ? '—' : number_format($lane['days'], 1) . ' days' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Shipment mix') }}</h2><p class="bi-sub">{{ __('Opened in the period') }}</p></header>
        @foreach (['type' => 'Import / export', 'mode' => 'Sea / air'] as $key => $title)
            @php($total = $mixTotal($a['mix'][$key]))
            <p class="bi-mix-title">{{ __((string) ($title)) }}</p>
            <div class="bi-stack" role="img" aria-label="{{ $title }}">
                @foreach ($a['mix'][$key] as $name => $count)
                    <span class="bi-mix-{{ $loop->index }}" style="width: {{ $count / $total * 100 }}%"></span>
                @endforeach
            </div>
            <p class="bi-mix-legend">
                @foreach ($a['mix'][$key] as $name => $count)
                    <span><i class="bi-dot bi-mix-{{ $loop->index }}"></i>{{ $name }} {{ number_format($count) }} ({{ number_format($count / $total * 100, 0) }}%)</span>
                @endforeach
            </p>
        @endforeach
        <p class="bi-mix-title">{{ __('Top ports of discharge') }}</p>
        @if (!$a['mix']['ports'])
            <p class="report-empty">{{ __('No shipments in this period.') }}</p>
        @else
            <table class="bi-table bi-table-compact">
                <tbody>
                    @foreach ($a['mix']['ports'] as $port => $count)
                        <tr><th scope="row">{{ $port }}</th><td class="num">{{ number_format($count) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Cargo volume') }}</h2><p class="bi-sub">{{ __('Opened in the period') }}</p></header>
        <dl class="bi-volume">
            <div><dt>{{ __('Volume') }}</dt><dd>{{ number_format($a['volume']['cbm'], 2) }} <small>{{ __('CBM') }}</small></dd></div>
            <div><dt>{{ __('Gross weight') }}</dt><dd>{{ number_format($a['volume']['weight'], 0) }} <small>{{ __('kg') }}</small></dd></div>
            <div><dt>{{ __('Packages') }}</dt><dd>{{ number_format($a['volume']['packages']) }}</dd></div>
        </dl>
        <p class="bi-mix-title">{{ __('Top clients') }}</p>
        @if (!$a['top_clients'])
            <p class="report-empty">{{ __('No shipments in this period.') }}</p>
        @else
            <table class="bi-table bi-table-compact">
                <thead><tr><th>{{ __('Client') }}</th><th class="num">{{ __('Shipments') }}</th><th class="num">{{ __('CBM') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['top_clients'] as $row)
                        <tr><td>{{ $row['client'] }}</td><td class="num">{{ number_format($row['shipments']) }}</td><td class="num">{{ number_format($row['cbm'], 1) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

{{-- People --}}
<section class="fcard bi-block">
    <header><h2>{{ __('Staff workload') }}</h2><p class="bi-sub">Open and late as of today; delivered and cycle time for the period (documents received to delivered)</p></header>
    @if (!$a['staff'])
        <p class="report-empty">{{ __('No assigned shipments.') }}</p>
    @else
        <table class="bi-table">
            <thead><tr><th>{{ __('Staff') }}</th><th class="num">{{ __('Open') }}</th><th class="num">{{ __('Late') }}</th><th class="num">{{ __('Delivered') }}</th><th class="num">{{ __('Avg cycle time') }}</th></tr></thead>
            <tbody>
                @foreach ($a['staff'] as $row)
                    <tr>
                        <td>{{ $row['staff'] }}</td>
                        <td class="num">{{ number_format($row['open']) }}</td>
                        <td class="num {{ $row['late'] ? 'bi-risk-text' : '' }}">{{ number_format($row['late']) }}</td>
                        <td class="num">{{ number_format($row['delivered']) }}</td>
                        <td class="num">{{ $row['cycle_days'] === null ? '—' : number_format($row['cycle_days'], 1) . ' days' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>

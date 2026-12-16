{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/partials/transactions.blade.php
    Feature: Reports - Transactions
    Purpose: Transaction report, focused on the job lifecycle and close-out: jobs opened and completed
             vs the previous period, turnaround, cancellation rate, open backlog by age, close-out
             issues, job value, corrections and cancellations, and work per staff member.
             Figures come from App\Services\TransactionAnalytics.
--}}

@php
    $a = $transactionAnalytics;
    $k = $a['kpis'];
    $p = $a['period'];
    $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y');
    $short = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y') : '—';
    $delta = function ($now, $before, bool $lowerIsBetter = false) {
        if ($now === null || $before === null) {
            return null;
        }
        if ($before <= 0) {
            return $now > 0 ? ['New this period', $lowerIsBetter ? 'down' : 'up'] : null;
        }
        $pct = ($now - $before) / $before * 100;
        $good = $lowerIsBetter ? $pct <= 0 : $pct >= 0;
        return [($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs previous', $good ? 'up' : 'down'];
    };
    $shipUrl = fn ($id) => route('shipments.show', $id);
    $status = fn ($s) => ucfirst((string) $s);
    $issues = $a['issues'];
    $openedDelta = $delta($k['opened'], $k['opened_prev']);
    $completedDelta = $delta($k['completed'], $k['completed_prev']);
    $taDelta = $delta($k['turnaround'], $k['turnaround_prev'], true);
@endphp

<p class="bi-period">
    {{ __('Period') }} {{ $fmtDate($p['from']) }} – {{ $fmtDate($p['to']) }}, {{ __('compared with') }} {{ $fmtDate($p['prev_from']) }} – {{ $fmtDate($p['prev_to']) }}. {{ __('A transaction is the whole job, from opening to close-out. Backlog and close-out issues are as of today') }}, {{ $fmtDate($p['today']) }}.
</p>

<section class="bi-kpis" aria-label="{{ __('Key figures') }}">
    <article class="fcard bi-kpi">
        <span>{{ __('Jobs opened') }}</span>
        <strong>{{ number_format($k['opened']) }}</strong>
        <small>{{ __('New transactions in the period') }}</small>
        @if ($openedDelta)<em class="bi-delta {{ $openedDelta[1] }}">{{ $openedDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Jobs completed') }}</span>
        <strong>{{ number_format($k['completed']) }}</strong>
        <small>{{ __('Closed out in the period') }}</small>
        @if ($completedDelta)<em class="bi-delta {{ $completedDelta[1] }}">{{ $completedDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Average turnaround') }}</span>
        <strong>{{ $k['turnaround'] === null ? '—' : number_format($k['turnaround'], 1) . ' days' }}</strong>
        <small>{{ __('Opened to completed') }}{{ $k['turnaround_median'] !== null ? ' · median ' . number_format($k['turnaround_median'], 1) . ' days' : '' }}</small>
        @if ($taDelta)<em class="bi-delta {{ $taDelta[1] }}">{{ $taDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi {{ ($k['cancel_rate'] ?? 0) >= 10 ? 'bi-kpi-alert' : '' }}">
        <span>{{ __('Cancellation rate') }}</span>
        <strong>{{ $k['cancel_rate'] === null ? '—' : number_format($k['cancel_rate'], 1) . '%' }}</strong>
        <small>{{ number_format($k['cancelled']) }} {{ __('of the jobs opened in the period') }}</small>
    </article>
    <article class="fcard bi-kpi {{ $k['backlog_old'] ? 'bi-kpi-alert' : '' }}">
        <span>{{ __('Open backlog') }}</span>
        <strong>{{ number_format($k['backlog']) }}</strong>
        <small>{{ __('Pending or ongoing') }} · {{ number_format($k['backlog_old']) }} {{ __('open 30+ days') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Value of open jobs') }}</span>
        <strong>{{ \App\Support\Money::text($k['backlog_value']) }}</strong>
        <small>{{ __('Billed on jobs not closed yet') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Average job value') }}</span>
        <strong>{{ $k['avg_value'] === null ? '—' : \App\Support\Money::text($k['avg_value']) }}</strong>
        <small>{{ __('Completed jobs') }} · {{ \App\Support\Money::text($k['completed_value']) }} {{ __('in all') }}</small>
    </article>
    <article class="fcard bi-kpi {{ $k['issues'] ? 'bi-kpi-alert' : '' }}">
        <span>{{ __('Close-out issues') }}</span>
        <strong>{{ number_format($k['issues']) }}</strong>
        <small>{{ __('Jobs that need a fix before they are truly done') }}</small>
    </article>
</section>

<div class="bi-grid bi-grid-wide">
    <section class="fcard report-chart bi-fill">
        <header><h2>{{ __('Opened vs completed') }}</h2><p class="bi-sub">{{ __('Per month, last 12 months. More opened than completed means the backlog is growing.') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="txn-trend" aria-label="{{ __('Jobs opened and completed per month') }}"></canvas></div>
    </section>
    <section class="fcard report-chart">
        <header><h2>{{ __('Backlog by age') }}</h2><p class="bi-sub">{{ __('Open jobs today, by days since opened') }}</p></header>
        @if (!$k['backlog'])
            <p class="report-empty">{{ __('No open jobs.') }}</p>
        @else
            <div class="report-canvas-wrap"><canvas role="img" id="txn-backlog" aria-label="{{ __('Open jobs by age') }}"></canvas></div>
            <p class="bi-note"><b>{{ number_format($k['backlog_old']) }}</b> {{ __('jobs open over 30 days, worth') }} {{ \App\Support\Money::text($a['backlog']['d30']['value']) }}.</p>
        @endif
    </section>
</div>

<section class="fcard bi-block">
    <header>
        <h2>{{ __('Close-out issues') }}</h2>
        <p class="bi-sub">{{ __('As of today. Each list shows up to 8 jobs (all in Export summary).') }}</p>
    </header>
    <div class="bi-grid">
        <div>
            <h3 class="bi-list">{{ __('Delivered, not closed') }} · {{ number_format($issues['not_closed']['count']) }}</h3>
            @if (!$issues['not_closed']['list'])
                <p class="report-empty">{{ __('Every delivered shipment is closed.') }}</p>
            @else
                <table class="bi-table bi-table-compact">
                    <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th class="num">{{ __('Opened') }}</th></tr></thead>
                    <tbody>
                        @foreach (array_slice($issues['not_closed']['list'], 0, 8) as $j)
                            <tr><td><a href="{{ $shipUrl($j->shipment_id) }}">{{ $j->reference_no }}</a></td><td>{{ $j->client_name }}</td><td class="num">{{ $short($j->created_date) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div>
            <h3 class="bi-list">{{ __('Completed, balance due') }} · {{ number_format($issues['unpaid']['count']) }}</h3>
            @if (!$issues['unpaid']['list'])
                <p class="report-empty">{{ __('Every completed job is fully paid.') }}</p>
            @else
                <table class="bi-table bi-table-compact">
                    <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th class="num">{{ __('Balance') }}</th></tr></thead>
                    <tbody>
                        @foreach (array_slice($issues['unpaid']['list'], 0, 8) as $j)
                            <tr><td><a href="{{ $shipUrl($j->shipment_id) }}">{{ $j->reference_no }}</a></td><td>{{ $j->client_name }}</td><td class="num bi-risk-text">@money($j->balance)</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="bi-note">{{ \App\Support\Money::text($issues['unpaid']['amount']) }} {{ __('still owed on closed jobs.') }}</p>
            @endif
        </div>
        <div>
            <h3 class="bi-list">{{ __('No bill') }} · {{ number_format($issues['no_bill']['count']) }}</h3>
            @if (!$issues['no_bill']['list'])
                <p class="report-empty">{{ __('Every active job has a bill.') }}</p>
            @else
                <table class="bi-table bi-table-compact">
                    <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @foreach (array_slice($issues['no_bill']['list'], 0, 8) as $j)
                            <tr><td><a href="{{ $shipUrl($j->shipment_id) }}">{{ $j->reference_no }}</a></td><td>{{ $j->client_name }}</td><td>{{ __((string) ($status($j->status))) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</section>

<div class="bi-grid">
    <section class="fcard report-chart">
        <header><h2>{{ __('Turnaround') }}</h2><p class="bi-sub">{{ __('Jobs completed in the period, by days to close') }}</p></header>
        @if (!$k['completed'])
            <p class="report-empty">{{ __('No jobs completed in this period.') }}</p>
        @else
            <div class="report-canvas-wrap"><canvas role="img" id="txn-turnaround" aria-label="{{ __('Completed jobs by turnaround') }}"></canvas></div>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Oldest open jobs') }}</h2><p class="bi-sub">{{ __('Pending or ongoing, longest first') }}</p></header>
        @if (!$a['oldest'])
            <p class="report-empty">{{ __('No open jobs.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Shipment') }}</th><th>{{ __('Client') }}</th><th>{{ __('Stage') }}</th><th class="num">{{ __('Days') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['oldest'] as $j)
                        <tr class="{{ $j->age > 30 ? 'bi-risk' : '' }}"><td><a href="{{ $shipUrl($j->shipment_id) }}">{{ $j->reference_no }}</a></td><td>{{ $j->client_name }}</td><td>{{ __((string) ($j->shipment_status ?: '—')) }}</td><td class="num">{{ $j->age }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('By staff') }}</h2><p class="bi-sub">{{ __('Assigned shipments · open today, completed in the period') }}</p></header>
        @if (!$a['staff'])
            <p class="report-empty">{{ __('No assigned jobs.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Staff') }}</th><th class="num">{{ __('Open') }}</th><th class="num">{{ __('30+ days') }}</th><th class="num">{{ __('Completed') }}</th><th class="num">{{ __('Avg days') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['staff'] as $r)
                        <tr><td>{{ $r['staff'] }}</td><td class="num">{{ number_format($r['open']) }}</td><td class="num {{ $r['old'] ? 'bi-risk-text' : '' }}">{{ number_format($r['old']) }}</td><td class="num">{{ number_format($r['completed']) }}</td><td class="num">{{ $r['turnaround'] === null ? '—' : number_format($r['turnaround'], 1) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

<section class="fcard bi-block">
    <header><h2>{{ __('Corrections and cancellations') }}</h2><p class="bi-sub">{{ __('Authorized corrections in the period, newest first · who made them and why') }}</p></header>
    @if (!$a['corrections'])
        <p class="report-empty">{{ __('No corrections in this period.') }}</p>
    @else
        <div class="bi-scroll">
            <table class="bi-table">
                <thead><tr><th>{{ __('When') }}</th><th>{{ __('Shipment') }}</th><th>{{ __('By') }}</th><th>{{ __('What changed') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['corrections'] as $c)
                        <tr><td>{{ \Illuminate\Support\Carbon::parse($c->created_at)->translatedFormat('M j, Y g:i A') }}</td><td><a href="{{ $shipUrl($c->shipment_id) }}">{{ $c->reference_no }}</a></td><td>{{ $c->by_name ?: __('System') }}</td><td>{{ $c->description }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

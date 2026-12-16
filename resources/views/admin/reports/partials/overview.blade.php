{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/partials/overview.blade.php
    Feature: Reports - Overview
    Purpose: Executive summary: headline figures vs the previous period, what needs attention today,
             a 12-month trend and a snapshot of each report with a link to it.
             Figures come from App\Services\OverviewAnalytics (which reuses the five report services).
--}}

@php
    $a = $overviewAnalytics;
    $k = $a['kpis'];
    $p = $a['period'];
    $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y');
    $delta = function ($now, $before) {
        if ($now === null || $before === null) {
            return null;
        }
        if ($before <= 0) {
            return $now > 0 ? ['New this period', 'up'] : null;
        }
        $pct = ($now - $before) / $before * 100;
        return [($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs previous', $pct >= 0 ? 'up' : 'down'];
    };
    $reportUrl = fn ($report) => $report === 'review'
        ? route('billing.index', ['view' => 'review'])
        : route('admin.reports', array_filter(['report' => $report, 'from' => $from, 'to' => $to, 'client_id' => $clientId ?: null]));
    $money = fn ($v) => \App\Support\Money::text($v);
    $cards = [
        ['Service revenue', $money($k['revenue']), $delta($k['revenue'], $k['revenue_prev']), 'Billed less duties and taxes', false],
        ['Collected', $money($k['collected']), $delta($k['collected'], $k['collected_prev']), $k['collection_rate'] === null ? 'Verified payments' : number_format($k['collection_rate'], 1) . '% of billed in the period', false],
        ['Owed to the business', $money($k['outstanding']), null, 'All unpaid bills, as of today', false],
        ['Overdue', $money($k['overdue']), null, 'Past the due date, as of today', $k['overdue'] > 0],
        ['Shipments opened', number_format($k['opened']), $delta($k['opened'], $k['opened_prev']), number_format($k['delivered']) . ' delivered in the period', false],
        ['On-time delivery', $k['on_time'] === null ? '—' : number_format($k['on_time'], 1) . '%', null, $k['on_time'] === null ? 'No deliveries with a due date' : 'Delivered by the due date', $k['on_time'] !== null && $k['on_time'] < 90],
        ['Active clients', number_format($k['active_clients']), $delta($k['active_clients'], $k['active_clients_prev']), 'Opened a shipment in the period', false],
        ['Open jobs', number_format($k['open_jobs']), null, number_format($k['open_jobs_old']) . ' open over 30 days', $k['open_jobs_old'] > 0],
    ];
    $panels = ['shipments' => 'Shipments', 'clients' => 'Clients', 'transactions' => 'Transactions', 'billing' => 'Billing & Payments', 'activity' => 'Activity'];
    $attention = array_values(array_filter($a['attention'], fn ($i) => $i['count'] > 0));
@endphp

<p class="bi-period">
    {{ __('Period') }} {{ $fmtDate($p['from']) }} – {{ $fmtDate($p['to']) }}, {{ __('compared with') }} {{ $fmtDate($p['prev_from']) }} – {{ $fmtDate($p['prev_to']) }}. {{ __('Amounts owed, overdue and open jobs are as of today. Each figure matches the report it links to.') }}
</p>

<section class="bi-kpis" aria-label="{{ __('Headline figures') }}">
    @foreach ($cards as [$label, $value, $d, $note, $alert])
        <article class="fcard bi-kpi {{ $alert ? 'bi-kpi-alert' : '' }}">
            <span>{{ __((string) ($label)) }}</span>
            <strong>{{ $value }}</strong>
            <small>{{ $note }}</small>
            @if ($d)<em class="bi-delta {{ $d[1] }}">{{ $d[0] }}</em>@endif
        </article>
    @endforeach
</section>

<div class="bi-grid bi-grid-wide">
    <section class="fcard report-chart bi-fill">
        <header><h2>{{ __('Revenue, collections and shipments') }}</h2><p class="bi-sub">{{ __('Per month, last 12 months · shipments on the right-hand axis') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="overview-trend" aria-label="{{ __('Service revenue, collected and shipments opened per month') }}"></canvas></div>
    </section>
    <section class="fcard">
        <header><h2>{{ __('Needs attention today') }}</h2><p class="bi-sub">{{ __('Open an item to see the list') }}</p></header>
        @if (!$attention)
            <p class="report-empty">{{ __('Nothing needs attention right now.') }}</p>
        @else
            <table class="bi-table">
                <tbody>
                    @foreach ($attention as $i)
                        <tr>
                            <td><a href="{{ $reportUrl($i['report']) }}">{{ __((string) ($i['label'])) }}</a></td>
                            <td class="num bi-risk-text"><b>{{ number_format($i['count']) }}</b></td>
                            <td class="num">{{ $i['amount'] === null ? '' : $money($i['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

<div class="bi-grid">
    @foreach ($panels as $key => $title)
        @continue(!$a['snapshot'][$key])
        <section class="fcard">
            <header><h2>{{ __((string) ($title)) }}</h2><p class="bi-sub"><a href="{{ $reportUrl($key) }}">{{ __('Open report →') }}</a></p></header>
            <table class="bi-table bi-table-compact">
                <tbody>
                    @foreach ($a['snapshot'][$key] as [$label, $value])
                        <tr><td>{{ __((string) ($label)) }}</td><td class="num"><b>{{ is_array($value) ? $money($value['money']) : $value }}</b></td></tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endforeach
</div>

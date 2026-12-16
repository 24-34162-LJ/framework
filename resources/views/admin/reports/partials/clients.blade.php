{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/partials/clients.blade.php
    Feature: Reports - Clients
    Purpose: Client report: active and new clients vs the previous period, repeat rate, revenue per
             client, revenue concentration, a scorecard per client, clients going quiet, overdue
             clients and new clients. Figures come from App\Services\ClientAnalytics.
--}}

@php
    $a = $clientAnalytics;
    $k = $a['kpis'];
    $p = $a['period'];
    $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y');
    $short = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y') : '—';
    $delta = function ($now, $before) {
        if ($before <= 0) {
            return $now > 0 ? ['New this period', 'up'] : null;
        }
        $pct = ($now - $before) / $before * 100;
        return [($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs previous', $pct >= 0 ? 'up' : 'down'];
    };
    $clientUrl = fn ($id) => route('admin.clients', ['id' => $id]);
    $activeDelta = $delta($k['active'], $k['active_prev']);
    $newDelta = $delta($k['new'], $k['new_prev']);
    $quietDays = \App\Services\ClientAnalytics::QUIET_DAYS;
@endphp

<p class="bi-period">
    {{ __('Period') }} {{ $fmtDate($p['from']) }} – {{ $fmtDate($p['to']) }}, {{ __('compared with') }} {{ $fmtDate($p['prev_from']) }} – {{ $fmtDate($p['prev_to']) }}. {{ __('A client counts as active when they open a shipment in the period. Overdue, going quiet and verification are as of today') }}, {{ $fmtDate($p['today']) }}.
</p>

<section class="bi-kpis" aria-label="{{ __('Key figures') }}">
    <article class="fcard bi-kpi">
        <span>{{ __('Active clients') }}</span>
        <strong>{{ number_format($k['active']) }}</strong>
        <small>{{ __('Opened a shipment · of') }} {{ number_format($k['accounts']) }} {{ __('accounts') }}</small>
        @if ($activeDelta)<em class="bi-delta {{ $activeDelta[1] }}">{{ $activeDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('New clients') }}</span>
        <strong>{{ number_format($k['new']) }}</strong>
        <small>{{ __('First shipment ever in the period') }}</small>
        @if ($newDelta)<em class="bi-delta {{ $newDelta[1] }}">{{ $newDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Repeat rate') }}</span>
        <strong>{{ $k['repeat_rate'] === null ? '—' : number_format($k['repeat_rate'], 1) . '%' }}</strong>
        <small>{{ __('Active clients with 2+ shipments') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Revenue per client') }}</span>
        <strong>{{ $k['revenue_per_client'] === null ? '—' : \App\Support\Money::text($k['revenue_per_client']) }}</strong>
        <small>{{ __('Service revenue, excluding duties and taxes') }}</small>
    </article>
    <article class="fcard bi-kpi {{ ($k['top5_share'] ?? 0) >= 50 ? 'bi-kpi-alert' : '' }}">
        <span title="{{ __('If a few clients bring most of the revenue, losing one hurts the business') }}">{{ __('Top 5 clients\' share') }}</span>
        <strong>{{ $k['top5_share'] === null ? '—' : number_format($k['top5_share'], 1) . '%' }}</strong>
        <small>{{ ($k['top5_share'] ?? 0) >= 50 ? __('High: revenue depends on a few clients') : __('Of service revenue · well spread') }}</small>
    </article>
    <article class="fcard bi-kpi {{ $k['with_overdue'] ? 'bi-kpi-alert' : '' }}">
        <span>{{ __('Clients with overdue bills') }}</span>
        <strong>{{ number_format($k['with_overdue']) }}</strong>
        <small>{{ __('Past the due date, not fully paid') }}</small>
    </article>
    <article class="fcard bi-kpi {{ $k['quiet'] ? 'bi-kpi-alert' : '' }}">
        <span>{{ __('Going quiet') }}</span>
        <strong>{{ number_format($k['quiet']) }}</strong>
        <small>{{ __('Active account, no shipment in') }} {{ $quietDays }}+ {{ __('days') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Not ID-verified') }}</span>
        <strong>{{ number_format($k['unverified']) }}</strong>
        <small>{{ __('Active accounts without a verified ID') }}</small>
    </article>
</section>

<div class="bi-grid bi-grid-wide">
    <section class="fcard report-chart bi-fill">
        <header><h2>{{ __('Active and new clients') }}</h2><p class="bi-sub">{{ __('Per month, last 12 months') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="client-trend" aria-label="{{ __('Active and new clients per month') }}"></canvas></div>
    </section>
    <section class="fcard report-chart">
        <header><h2>{{ __('Revenue concentration') }}</h2><p class="bi-sub">{{ __('Top 10 clients by service revenue, this period') }}</p></header>
        @if (!$a['concentration'])
            <p class="report-empty">{{ __('No service revenue in this period.') }}</p>
        @else
            <div class="report-canvas-wrap"><canvas role="img" id="client-concentration" aria-label="{{ __('Service revenue of the top 10 clients') }}"></canvas></div>
            <p class="bi-note">{{ __('Top 5 clients bring') }} <b>{{ number_format($k['top5_share'] ?? 0, 1) }}%</b> {{ __('of') }} {{ \App\Support\Money::text($a['revenue_total']) }} {{ __('service revenue.') }}</p>
        @endif
    </section>
</div>

<section class="fcard bi-block">
    <header>
        <h2>{{ __('Client scorecard') }}</h2>
        <p class="bi-sub">{{ __('Clients that shipped, were billed or still owe money · highest service revenue first · top 15 (all in Export summary)') }}</p>
    </header>
    @if (!$a['scorecard'])
        <p class="report-empty">{{ __('No client activity in this period.') }}</p>
    @else
        <div class="bi-scroll">
            <table class="bi-table">
                <thead>
                    <tr>
                        <th>{{ __('Client') }}</th><th class="num">{{ __('Shipments') }}</th><th class="num">{{ __('Billed') }}</th><th class="num">{{ __('Service revenue') }}</th>
                        <th class="num">{{ __('Collected') }}</th><th class="num">{{ __('Outstanding') }}</th><th class="num">{{ __('Overdue') }}</th><th class="num">{{ __('Days to pay') }}</th><th class="num">{{ __('Last shipment') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($a['scorecard'] as $r)
                        <tr>
                            <td><a href="{{ $clientUrl($r['client_id']) }}">{{ $r['client'] }}</a>@if (!$r['verified'])<span class="bi-tag" title="{{ __('ID not verified yet') }}">{{ __('unverified') }}</span>@endif</td>
                            <td class="num">{{ number_format($r['shipments']) }}</td>
                            <td class="num">@money($r['billed'])</td>
                            <td class="num">@money($r['revenue'])</td>
                            <td class="num">@money($r['collected'])</td>
                            <td class="num">@money($r['outstanding'])</td>
                            <td class="num {{ $r['overdue'] > 0 ? 'bi-risk-text' : '' }}">@money($r['overdue'])</td>
                            <td class="num">{{ $r['pay_days'] === null ? '—' : number_format($r['pay_days'], 1) }}</td>
                            <td class="num">{{ $short($r['last_shipment']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<div class="bi-grid">
    <section class="fcard">
        <header><h2>{{ __('Going quiet') }}</h2><p class="bi-sub">{{ __('No shipment in') }} {{ $quietDays }}+ {{ __('days. Call before they move to another broker.') }}</p></header>
        @if (!$a['quiet_list'])
            <p class="report-empty">{{ __('Every active client shipped in the last') }} {{ $quietDays }} {{ __('days.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Client') }}</th><th class="num">{{ __('Last shipment') }}</th><th class="num">{{ __('Days') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['quiet_list'] as $r)
                        <tr class="{{ $r['days_since'] > 120 ? 'bi-risk' : '' }}"><td><a href="{{ $clientUrl($r['client_id']) }}">{{ $r['client'] }}</a></td><td class="num">{{ $short($r['last_shipment']) }}</td><td class="num">{{ $r['days_since'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Clients with overdue bills') }}</h2><p class="bi-sub">{{ __('As of today, largest first') }}</p></header>
        @if (!$a['slow_payers'])
            <p class="report-empty">{{ __('No client has overdue bills.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Client') }}</th><th class="num">{{ __('Overdue') }}</th><th class="num">{{ __('Days to pay') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['slow_payers'] as $r)
                        <tr><td><a href="{{ $clientUrl($r['client_id']) }}">{{ $r['client'] }}</a></td><td class="num bi-risk-text">@money($r['overdue'])</td><td class="num">{{ $r['pay_days'] === null ? '—' : number_format($r['pay_days'], 1) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('New clients') }}</h2><p class="bi-sub">{{ __('First shipment in this period') }}</p></header>
        @if (!$a['new_list'])
            <p class="report-empty">{{ __('No new clients in this period.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Client') }}</th><th class="num">{{ __('Shipments') }}</th><th class="num">{{ __('First') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['new_list'] as $r)
                        <tr><td><a href="{{ $clientUrl($r['client_id']) }}">{{ $r['client'] }}</a></td><td class="num">{{ number_format($r['shipments']) }}</td><td class="num">{{ $short($r['first_shipment']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

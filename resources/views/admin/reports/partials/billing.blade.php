{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/partials/billing.blade.php
    Feature: Reports - Billing & Payments
    Purpose: Receivables report: money KPIs with change vs the previous period, billed vs collected trend,
             aging, revenue by charge type, top clients, payments and work still to bill.
             Figures come from App\Services\BillingAnalytics.
--}}

@php
    $k = $analytics['kpis'];
    $p = $analytics['period'];
    $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y');
    // Change vs previous period: [text, css class]. Up is good for money in; null when nothing to compare.
    $delta = function ($now, $before) {
        if ($before <= 0) {
            return $now > 0 ? ['New this period', 'up'] : null;
        }
        $pct = ($now - $before) / $before * 100;
        return [($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs previous', $pct >= 0 ? 'up' : 'down'];
    };
    $billedDelta = $delta($k['billed'], $k['billed_prev']);
    $revenueDelta = $delta($k['service_revenue'], $k['service_revenue_prev']);
    $collectedDelta = $delta($k['collected'], $k['collected_prev']);
    $agingTotal = max(0.01, array_sum(array_column($analytics['aging'], 'amount')));
    $chargeTotal = max(0.01, array_sum(array_column($analytics['charge_types'], 'amount')));
    $pipelineTotal = max(0.01, array_sum(array_column($analytics['pipeline'], 'amount')));
    $billUrl = fn ($id) => route('billing.index', ['view' => 'detail', 'id' => $id]);
@endphp

<p class="bi-period">
    {{ __('Period') }} {{ $fmtDate($p['from']) }} – {{ $fmtDate($p['to']) }}, {{ __('compared with') }} {{ $fmtDate($p['prev_from']) }} – {{ $fmtDate($p['prev_to']) }}. {{ __('Outstanding, overdue and aging are as of today') }}, {{ $fmtDate($p['today']) }}.
</p>

{{-- Key figures --}}
<section class="bi-kpis" aria-label="{{ __('Key figures') }}">
    <article class="fcard bi-kpi">
        <span>{{ __('Billed') }}</span>
        <strong>@money($k['billed'])</strong>
        <small>{{ number_format($k['bills']) }} {{ \Illuminate\Support\Str::plural('bill', $k['bills']) }}</small>
        @if ($billedDelta)<em class="bi-delta {{ $billedDelta[1] }}">{{ $billedDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Service revenue') }}</span>
        <strong>@money($k['service_revenue'])</strong>
        <small title="{{ __('Duties and taxes are collected for the Bureau of Customs and passed on, so they are not income.') }}">{{ __('Excludes') }} {{ \App\Support\Money::text($k['pass_through']) }} {{ __('duties and taxes') }}</small>
        @if ($revenueDelta)<em class="bi-delta {{ $revenueDelta[1] }}">{{ $revenueDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Collected') }}</span>
        <strong>@money($k['collected'])</strong>
        <small>{{ __('Verified payments received in the period') }}</small>
        @if ($collectedDelta)<em class="bi-delta {{ $collectedDelta[1] }}">{{ $collectedDelta[0] }}</em>@endif
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Collection rate') }}</span>
        <strong>{{ $k['collection_rate'] === null ? '—' : number_format($k['collection_rate'], 1) . '%' }}</strong>
        <small>{{ __('Of this period\'s bills, already paid') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Outstanding today') }}</span>
        <strong>@money($k['outstanding'])</strong>
        <small>{{ number_format($k['open_bills']) }} {{ __('open') }} {{ \Illuminate\Support\Str::plural('bill', $k['open_bills']) }}</small>
    </article>
    <article class="fcard bi-kpi bi-kpi-alert">
        <span>{{ __('Overdue today') }}</span>
        <strong>@money($k['overdue'])</strong>
        <small>{{ number_format($k['overdue_bills']) }} {{ \Illuminate\Support\Str::plural('bill', $k['overdue_bills']) }} · {{ number_format($k['overdue_share'], 1) }}% {{ __('of outstanding') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span title="{{ __('Days Sales Outstanding: outstanding today ÷ billed in the last 90 days × 90') }}">{{ __('DSO') }}</span>
        <strong>{{ $k['dso'] === null ? '—' : $k['dso'] . ' days' }}</strong>
        <small>{{ __('Average days to turn a bill into cash') }}</small>
    </article>
    <article class="fcard bi-kpi">
        <span>{{ __('Payment speed') }}</span>
        <strong>{{ $k['avg_days_to_pay'] === null ? '—' : number_format($k['avg_days_to_pay'], 1) . ' days' }}</strong>
        <small>{{ __('Bill to payment · verified in') }} {{ $k['avg_days_to_verify'] === null ? '—' : number_format($k['avg_days_to_verify'], 1) . ' days' }}</small>
    </article>
</section>

{{-- Trend and aging --}}
<div class="bi-grid bi-grid-wide">
    <section class="fcard report-chart bi-fill">
        <header><h2>{{ __('Billed vs collected') }}</h2><p class="bi-sub">{{ __('Last 12 months') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="billing-trend" aria-label="{{ __('Billed and collected amounts per month for the last 12 months') }}"></canvas></div>
    </section>
    <section class="fcard report-chart">
        <header><h2>{{ __('Receivables aging') }}</h2><p class="bi-sub">{{ __('Open balances by days past due') }}</p></header>
        @if ($k['outstanding'] <= 0)
            <p class="report-empty">{{ __('Nothing outstanding. Every bill is paid.') }}</p>
        @else
            <div class="report-canvas-wrap"><canvas role="img" id="billing-aging" aria-label="{{ __('Open balances by days past due') }}"></canvas></div>
            <table class="bi-table bi-table-compact">
                <tbody>
                    @foreach (\App\Services\BillingAnalytics::AGING_BUCKETS as $key => $label)
                        @php($bucket = $analytics['aging'][$key])
                        <tr class="{{ $key === 'd90' && $bucket['amount'] > 0 ? 'bi-risk' : '' }}">
                            <th scope="row">{{ __((string) ($label)) }}</th>
                            <td class="num">@money($bucket['amount'])</td>
                            <td class="num muted">{{ number_format($bucket['amount'] / $agingTotal * 100, 1) }}%</td>
                            <td class="num muted">{{ $bucket['count'] }} {{ \Illuminate\Support\Str::plural('bill', $bucket['count']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

{{-- What we bill for, and who --}}
<div class="bi-grid">
    <section class="fcard report-chart">
        <header><h2>{{ __('Billed by charge type') }}</h2><p class="bi-sub">{{ __('This period') }}</p></header>
        @if (!$analytics['charge_types'])
            <p class="report-empty">{{ __('No bills in this period.') }}</p>
        @else
            <div class="report-canvas-wrap bi-canvas-small"><canvas role="img" id="billing-charges" aria-label="{{ __('Billed amount by charge type') }}"></canvas></div>
            <table class="bi-table bi-table-compact">
                <tbody>
                    @foreach ($analytics['charge_types'] as $row)
                        <tr>
                            <th scope="row">{{ __((string) ($row['type'])) }}@if ($row['pass_through'])<span class="bi-tag" title="{{ __('Collected for Customs and passed on; not revenue') }}">{{ __('pass-through') }}</span>@endif</th>
                            <td class="num">@money($row['amount'])</td>
                            <td class="num muted">{{ number_format($row['amount'] / $chargeTotal * 100, 1) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Top clients by billed') }}</h2><p class="bi-sub">{{ __('This period') }}</p></header>
        @if (!$analytics['top_billed'])
            <p class="report-empty">{{ __('No bills in this period.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Client') }}</th><th class="num">{{ __('Billed') }}</th><th class="num">{{ __('Bills') }}</th></tr></thead>
                <tbody>
                    @foreach ($analytics['top_billed'] as $row)
                        <tr><td>{{ $row['client'] }}</td><td class="num">@money($row['amount'])</td><td class="num">{{ $row['bills'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Clients with the most overdue') }}</h2><p class="bi-sub">{{ __('As of today') }}</p></header>
        @if (!$analytics['top_overdue'])
            <p class="report-empty">{{ __('No overdue bills.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Client') }}</th><th class="num">{{ __('Overdue') }}</th><th class="num">{{ __('Oldest') }}</th></tr></thead>
                <tbody>
                    @foreach ($analytics['top_overdue'] as $row)
                        <tr class="{{ $row['oldest'] > 90 ? 'bi-risk' : '' }}"><td>{{ $row['client'] }} <span class="muted">· {{ $row['bills'] }} {{ \Illuminate\Support\Str::plural('bill', $row['bills']) }}</span></td><td class="num">@money($row['amount'])</td><td class="num">{{ $row['oldest'] }} {{ __('days') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

{{-- Money coming in --}}
<div class="bi-grid">
    <section class="fcard">
        <header><h2>{{ __('Collected by payment method') }}</h2><p class="bi-sub">{{ __('Verified, this period') }}</p></header>
        @if (!$analytics['methods'])
            <p class="report-empty">{{ __('No verified payments in this period.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Method') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Payments') }}</th></tr></thead>
                <tbody>
                    @foreach ($analytics['methods'] as $row)
                        <tr><td>{{ $row['method'] }}</td><td class="num">@money($row['amount'])</td><td class="num">{{ $row['count'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Payments recorded') }}</h2><p class="bi-sub">{{ __('By review status, this period') }}</p></header>
        <div class="bi-stack" role="img" aria-label="{{ __('Payment amounts by review status') }}">
            @foreach (['verified' => 'Verified', 'pending' => 'Pending review', 'rejected' => 'Rejected'] as $status => $label)
                @php($row = $analytics['pipeline'][$status])
                @if ($row['amount'] > 0)<span class="bi-stack-{{ $status }}" style="width: {{ $row['amount'] / $pipelineTotal * 100 }}%"></span>@endif
            @endforeach
        </div>
        <table class="bi-table">
            <tbody>
                @foreach (['verified' => 'Verified', 'pending' => 'Pending review', 'rejected' => 'Rejected'] as $status => $label)
                    @php($row = $analytics['pipeline'][$status])
                    <tr><th scope="row"><i class="bi-dot bi-stack-{{ $status }}"></i>{{ __((string) ($label)) }}</th><td class="num">@money($row['amount'])</td><td class="num muted">{{ $row['count'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </section>
    <section class="fcard">
        <header><h2>{{ __('Work not billed yet') }}</h2><p class="bi-sub">{{ __('Released or delivered, no bill') }}</p></header>
        @if (!$analytics['unbilled']['count'])
            <p class="report-empty">{{ __('Every released shipment has a bill.') }}</p>
        @else
            <p class="bi-big">{{ number_format($analytics['unbilled']['count']) }} {{ \Illuminate\Support\Str::plural('shipment', $analytics['unbilled']['count']) }}</p>
            <ul class="bi-list">
                @foreach ($analytics['unbilled']['list'] as $row)
                    <li><a href="{{ route('shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a> <span class="muted">· {{ $row->client_name }} · {{ __((string) ($row->current_status)) }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

{{-- To act on --}}
<div class="bi-grid bi-grid-half">
    <section class="fcard">
        <header><h2>{{ __('Most overdue bills') }}</h2><p class="bi-sub">{{ __('Follow up first') }}</p></header>
        @if (!$analytics['overdue_list'])
            <p class="report-empty">{{ __('No overdue bills.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Bill') }}</th><th>{{ __('Client') }}</th><th class="num">{{ __('Balance') }}</th><th class="num">{{ __('Late') }}</th></tr></thead>
                <tbody>
                    @foreach ($analytics['overdue_list'] as $bill)
                        <tr class="{{ $bill->days_late > 90 ? 'bi-risk' : '' }}"><td><a href="{{ $billUrl($bill->billing_id) }}">{{ $bill->billing_no }}</a></td><td>{{ $bill->client_name }}</td><td class="num">@money($bill->balance)</td><td class="num">{{ $bill->days_late }} {{ __('days') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="fcard">
        <header><h2>{{ __('Due in the next 7 days') }}</h2><p class="bi-sub">{{ __('Remind before they are late') }}</p></header>
        @if (!$analytics['due_soon'])
            <p class="report-empty">{{ __('Nothing due in the next 7 days.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Bill') }}</th><th>{{ __('Client') }}</th><th class="num">{{ __('Balance') }}</th><th class="num">{{ __('Due') }}</th></tr></thead>
                <tbody>
                    @foreach ($analytics['due_soon'] as $bill)
                        <tr><td><a href="{{ $billUrl($bill->billing_id) }}">{{ $bill->billing_no }}</a></td><td>{{ $bill->client_name }}</td><td class="num">@money($bill->balance)</td><td class="num">{{ \Illuminate\Support\Carbon::parse($bill->due_date)->translatedFormat('M j') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

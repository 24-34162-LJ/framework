{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/index.blade.php
    Feature: Admin - Reports
    Purpose: Admin reports page.
--}}

<x-app-layout :title="$labels[$report]" active="reports">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/reports.css') }}?v=21" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" defer></script>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const palette = ['#395886', '#38a6a0', '#f0a33a', '#8b78c6', '#e16b6b', '#6b9b54', '#576782', '#c477a8'];
                const isActivity = @json($report === 'activity');

                const renderCharts = (root, animate) => {
                    if (!window.Chart) return;
                    let payload = {};
                    try { payload = JSON.parse(root.dataset.charts || '{}'); } catch (e) { return; }
                    Object.entries(payload).forEach(([canvasId, chart]) => {
                        const canvas = document.getElementById(canvasId);
                        if (!canvas || !chart.labels.length) return;
                        Chart.getChart(canvas)?.destroy();
                        buildChart(canvas, canvasId, chart, animate);
                    });
                };
                // Volume over time: days up to a month, then weeks, then months. Empty periods count as 0.
                const range = { from: @json($from), to: @json($to) };
                const groupByPeriod = (chart) => {
                    const DAY = 86400000;
                    const time = (d) => Date.parse(d + 'T00:00:00Z');
                    const days = (time(range.to) - time(range.from)) / DAY + 1;
                    const unit = days <= 31 ? 'day' : (days <= 120 ? 'week' : 'month');
                    const start = (t) => {
                        const d = new Date(t);
                        if (unit === 'week') return t - ((d.getUTCDay() + 6) % 7) * DAY; // Monday
                        return unit === 'month' ? Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1) : t;
                    };
                    const next = (t) => {
                        const d = new Date(t);
                        return unit === 'month' ? Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 1) : t + (unit === 'week' ? 7 : 1) * DAY;
                    };
                    const totals = new Map();
                    chart.labels.forEach((d, i) => {
                        const key = start(time(d));
                        totals.set(key, (totals.get(key) || 0) + chart.values[i]);
                    });
                    const keys = [...totals.keys()];
                    const first = unit === 'day' ? time(range.from) : Math.min(...keys);
                    const last = unit === 'day' ? time(range.to) : Math.max(...keys);
                    const format = new Intl.DateTimeFormat('en-US', unit === 'month'
                        ? { month: 'short', year: '2-digit', timeZone: 'UTC' } : { month: 'short', day: 'numeric', timeZone: 'UTC' });
                    const labels = [], values = [];
                    for (let t = first; t <= last; t = next(t)) {
                        labels.push((unit === 'week' ? 'Week of ' : '') + format.format(t));
                        values.push(totals.get(t) || 0);
                    }
                    return { type: unit === 'day' ? 'line' : 'bar', labels, values, unit };
                };
                // Money charts (billing report): amounts arrive already in the viewer's display currency
                const moneyFmt = (chart) => {
                    const nf = new Intl.NumberFormat('en-US', { maximumFractionDigits: ['JPY', 'KRW', 'IDR', 'HUF', 'ISK'].includes(chart.currency) ? 0 : 2 });
                    const compact = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });
                    const end = chart.suffix || '';
                    return { full: (v) => chart.symbol + nf.format(v) + end, short: (v) => chart.symbol + compact.format(v) };
                };
                const buildMoneyChart = (canvas, chart, animate) => {
                    const fmt = moneyFmt(chart);
                    if (chart.type === 'money-doughnut') {
                        return new Chart(canvas, {
                            type: 'doughnut',
                            data: { labels: chart.labels, datasets: [{ data: chart.values, backgroundColor: chart.colors || palette, borderColor: '#fff', borderWidth: 1 }] },
                            options: {
                                animation: animate ? undefined : false, responsive: true, maintainAspectRatio: false, cutout: '62%',
                                plugins: { legend: { display: false }, tooltip: { callbacks: { label: (c) => ' ' + c.label + ': ' + fmt.full(c.parsed) } } }
                            }
                        });
                    }
                    const two = chart.datasets.length > 1;
                    const flat = !!chart.horizontal; // horizontal bars: long category names stay readable
                    const value = flat ? 'x' : 'y';
                    return new Chart(canvas, {
                        type: 'bar',
                        data: {
                            labels: chart.labels,
                            // A dataset with line: true is a count on its own right-hand axis (e.g. shipments over money bars)
                            datasets: chart.datasets.map((d, i) => d.line ? {
                                type: 'line', label: d.label, data: d.values, yAxisID: 'y1', order: 0, tension: 0,
                                borderColor: '#f59e0b', backgroundColor: '#f59e0b', borderWidth: 2, pointRadius: 3
                            } : {
                                label: d.label, data: d.values, borderRadius: 4, maxBarThickness: two && !chart.stacked ? 18 : 40, order: 1,
                                backgroundColor: chart.stacked ? chart.colors[i] : (chart.colors || (i === 0 ? '#395886' : '#38a6a0'))
                            })
                        },
                        options: {
                            animation: animate ? undefined : false, responsive: true, maintainAspectRatio: false,
                            indexAxis: flat ? 'y' : 'x',
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: two, position: 'bottom' },
                                tooltip: { callbacks: { label: (c) => ' ' + c.dataset.label + ': ' + (c.dataset.yAxisID === 'y1' ? c.parsed.y.toLocaleString() : fmt.full(c.parsed[value])) } }
                            },
                            scales: {
                                [flat ? 'y' : 'x']: { stacked: !!chart.stacked, grid: { display: false } },
                                [value]: { beginAtZero: true, stacked: !!chart.stacked, grid: { color: '#e6ebf4' }, ticks: { callback: (v) => fmt.short(v) } },
                                ...(chart.datasets.some((d) => d.line) ? { y1: { position: 'right', beginAtZero: true, grid: { display: false }, ticks: { precision: 0 } } } : {})
                            }
                        }
                    });
                };
                const buildChart = (canvas, canvasId, chart, animate) => {
                    if (String(chart.type).startsWith('money-')) return buildMoneyChart(canvas, chart, animate);
                    const volume = canvasId.includes('daily');
                    if (volume) chart = groupByPeriod(chart);
                    const horizontal = canvasId === 'report-status' && isActivity;
                    const isLine = chart.type === 'line';
                    new Chart(canvas, {
                        type: chart.type,
                        data: {
                            labels: chart.labels,
                            datasets: [{
                                label: canvasId.includes('daily') ? 'Records' : 'Count',
                                data: chart.values,
                                backgroundColor: isLine ? 'rgba(70,107,162, 0.18)' : (volume ? '#395886' : palette),
                                hoverBackgroundColor: volume && !isLine ? '#38a6a0' : undefined,
                                borderColor: isLine ? '#395886' : '#fff',
                                borderWidth: isLine ? 2 : (volume ? 0 : 1),
                                maxBarThickness: 44,
                                borderRadius: horizontal || (volume && !isLine) ? 6 : 0,
                                fill: isLine,
                                tension: 0.35,
                                cubicInterpolationMode: 'monotone',
                                pointRadius: 0,
                                pointHoverRadius: 5,
                                pointHitRadius: 12
                            }]
                        },
                        options: {
                            animation: animate ? undefined : false,
                            responsive: true,
                            maintainAspectRatio: false,
                            indexAxis: horizontal ? 'y' : 'x',
                            interaction: volume ? { mode: 'index', intersect: false } : undefined,
                            plugins: {
                                legend: {
                                    display: chart.type === 'doughnut',
                                    position: 'bottom'
                                }
                            },
                            scales: chart.type === 'doughnut' ? {} : {
                                x: {
                                    beginAtZero: true,
                                    title: { display: volume, text: 'Per ' + chart.unit },
                                    ticks: {
                                        precision: 0,
                                        maxRotation: volume ? 0 : 45,
                                        autoSkipPadding: 12,
                                        minRotation: 0
                                    },
                                    grid: {
                                        display: !horizontal && !volume
                                    }
                                },
                                y: {
                                    beginAtZero: volume,
                                    ticks: {
                                        precision: 0
                                    },
                                    grid: {
                                        display: horizontal || volume,
                                        color: '#e6ebf4'
                                    }
                                }
                            }
                        }
                    });
                };

                let live = document.getElementById('report-live');
                if (!live) return;
                renderCharts(live, true);

                // ---- Live refresh: LivePoll asks a small cached version code; when it changes, re-fetch
                // this same URL (same filters) and swap #report-live if it changed.
                const dot = document.getElementById('reportLiveDot');
                const text = document.getElementById('reportLiveText');
                const toggle = document.getElementById('reportLiveToggle');
                let paused = false, lastUpdate = new Date(), poll = null;
                let known = @json(\App\Http\Controllers\Admin\LiveVersionController::current());
                const clock = new Intl.DateTimeFormat(document.documentElement.lang || undefined, { hour: 'numeric', minute: '2-digit' });

                // Shows the time of the last update (not "N s ago"), so no timer is needed to keep it true.
                const setStatus = () => {
                    dot.classList.toggle('is-off', paused);
                    text.textContent = (paused ? t('Paused') : t('Live')) + ' · ' + t('updated :time', { time: clock.format(lastUpdate) });
                };

                // Fetch a report URL and swap in its live region (plus the bits of the header that depend on the filters).
                let loadSeq = 0;
                const load = async (url, { animate = false, headerToo = false } = {}) => {
                    const seq = ++loadSeq;
                    const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', credentials: 'same-origin' });
                    const html = await res.text();
                    if (seq !== loadSeq) return true; // a newer request superseded this one
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const next = doc.getElementById('report-live');
                    if (!res.ok || !next) return false;
                    if (next.innerHTML !== live.innerHTML || next.dataset.charts !== live.dataset.charts) {
                        live.replaceWith(next);
                        live = next;
                        renderCharts(live, animate);
                    }
                    if (headerToo) {
                        ['reportApplied', 'reportTabs'].forEach((id) => {
                            const fresh = doc.getElementById(id);
                            if (fresh) document.getElementById(id).innerHTML = fresh.innerHTML;
                        });
                        ['reportExport', 'reportExportSummary'].forEach((id) => {
                            const exp = doc.getElementById(id), mine = document.getElementById(id);
                            if (exp && mine) mine.href = exp.getAttribute('href');
                        });
                    }
                    lastUpdate = new Date();
                    return true;
                };

                const startPolling = () => LivePoll.start({
                    url: @json(route('admin.live.version')),
                    every: 15000,
                    onData: (data) => {
                        if (!data.version || data.version === known) return false;
                        // Remember the new version only once the report is in; a failed download is
                        // retried on the next check instead of being skipped.
                        const next = data.version;
                        load(window.location.href).then((ok) => {
                            if (ok) { known = next; setStatus(); }
                        }).catch(() => {});
                        return true;
                    },
                });

                // ---- Filters and paging apply without a page reload; the URL stays shareable/bookmarkable.
                const form = document.getElementById('reportFilters');
                const navigateTo = async (url, push = true) => {
                    if (push) history.pushState(null, '', url);
                    live.setAttribute('aria-busy', 'true');
                    try {
                        if (!(await load(url, { animate: true, headerToo: true }))) window.location.href = url;
                    } catch (e) {
                        window.location.href = url; // fall back to a normal page load
                    } finally {
                        live.setAttribute('aria-busy', 'false');
                        setStatus();
                    }
                };
                const formUrl = () => {
                    const params = new URLSearchParams();
                    new FormData(form).forEach((value, key) => { if (String(value).trim() !== '') params.set(key, value); });
                    return form.action + (params.toString() ? '?' + params : '');
                };
                if (form) {
                    form.addEventListener('submit', (e) => { e.preventDefault(); navigateTo(formUrl()); });
                    form.querySelectorAll('select, input[type="date"]').forEach((el) => el.addEventListener('change', () => navigateTo(formUrl())));
                    let typing;
                    form.querySelector('input[name="q"]')?.addEventListener('input', () => {
                        clearTimeout(typing);
                        typing = setTimeout(() => navigateTo(formUrl()), 400);
                    });
                }
                // Pagination links inside the live region
                document.addEventListener('click', (e) => {
                    const a = e.target.closest('#report-live a[href]');
                    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || a.target) return;
                    const url = new URL(a.href, window.location.href);
                    if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) return;
                    e.preventDefault();
                    navigateTo(url.href);
                });
                window.addEventListener('popstate', () => {
                    const params = new URL(window.location.href).searchParams;
                    if (form) {
                        form.querySelectorAll('input[name], select[name]').forEach((el) => {
                            if (el.type === 'hidden') return;
                            if (params.has(el.name)) el.value = params.get(el.name);
                            else if (el.type !== 'date') el.value = '';
                        });
                    }
                    navigateTo(window.location.href, false);
                });

                toggle.addEventListener('click', () => {
                    paused = !paused;
                    toggle.textContent = paused ? 'Resume' : 'Pause';
                    toggle.setAttribute('aria-pressed', String(paused));
                    if (paused) { poll.stop(); } else { poll = startPolling(); poll.now(); }
                    setStatus();
                });
                poll = startPolling();
                setStatus();
            });
        </script>
    @endpush
    <div class="page report-page">
        <header class="page-head">
            <div>
                <h1>{{ $labels[$report] }}</h1>
                <p class="report-live-status" aria-live="polite">
                    <span class="report-live-dot" id="reportLiveDot" aria-hidden="true"></span>
                    <span id="reportLiveText">{{ __('Live · updated just now') }}</span>
                    <button type="button" class="report-live-toggle" id="reportLiveToggle" aria-pressed="false">{{ __('Pause') }}</button>
                </p>
            </div>
            <div class="report-actions">
                @if (in_array($report, ['billing', 'shipments', 'clients', 'transactions', 'activity'], true))<a class="btn btn-secondary" id="reportExportSummary" data-export href="{{ route('admin.reports', array_merge(request()->query(), ['export' => 'csv', 'part' => 'summary'])) }}">{{ __('Export summary') }}</a>@endif
                <a class="btn btn-primary" id="reportExport" data-export href="{{ route('admin.reports', array_merge(request()->query(), ['export' => 'csv'])) }}">{{ __('Export CSV') }}</a>
            </div>
        </header>
        <nav class="report-tabs" id="reportTabs" aria-label="{{ __('Report categories') }}">
            <a class="{{ $report === 'overview' ? 'active' : '' }}"
                href="{{ route('admin.reports', ['from' => $from, 'to' => $to]) }}">{{ __('Overview') }}</a>
            @foreach ($tabs as $key => $label)
                <a class="{{ $report === $key ? 'active' : '' }}"
                    href="{{ route('admin.reports', ['report' => $key, 'from' => $from, 'to' => $to]) }}">{{ __((string) ($label)) }}</a>
            @endforeach
            <a href="{{ route('admin.forecasting') }}">{{ __('Forecasting') }}</a>
        </nav>
        <form class="fcard report-filters" id="reportFilters" method="get" action="{{ route('admin.reports') }}">
            <input type="hidden" name="report" value="{{ $report }}">
            <label><span>{{ __('Date from') }}</span>
                <input type="date" name="from" value="{{ $from }}"></label>
            <label><span>{{ __('Date to') }}</span>
                <input type="date" name="to" value="{{ $to }}"></label>
            @if ($report !== 'activity')
                <label><span>{{ __('Client') }}</span>
                    <select name="client_id">
                        <option value="">{{ __('All clients') }}</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->client_id }}" @selected($clientId === $client->client_id)>{{ $client->client_name }}</option>
                        @endforeach
                    </select></label>@endif @if ($report !== 'overview')
                    <label><span>{{ $report === 'clients' ? __('Client status') : ($report === 'billing' ? __('Bill status') : ($report === 'activity' ? __('Activity type') : __('Status'))) }}</span>
                        <select name="filter">
                            <option value="">{{ __('All') }} {{ $report === 'activity' ? 'types' : 'statuses' }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status['value'] }}" @selected($filter === $status['value'])>{{ __((string) ($status['label'])) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="report-query">
                        <span>{{ __('Search') }}</span>
                        <input data-suggest="shipment,client,bill" name="q" value="{{ $search }}" placeholder="{{ __('Reference, client or record') }}"></label>
                @endif
                <button class="btn btn-primary" type="submit">{{ __('Apply Filters') }}</button>
                <a class="btn btn-secondary" href="{{ route('admin.reports', $report === 'overview' ? [] : ['report' => $report]) }}">{{ __('Clear Filters') }}</a>
                <small id="reportApplied">{{ __('Applied') }}: {{ \Illuminate\Support\Carbon::parse($from)->translatedFormat('M d, Y') }} –
                    {{ \Illuminate\Support\Carbon::parse($to)->translatedFormat('M d, Y') }} · {{ __((string) ($scopeLabel)) }}</small>
        </form>

        {{-- Everything below is re-fetched every 15 seconds and swapped in place (live data). --}}
        <div id="report-live" data-charts="{{ json_encode($chartPayload) }}">
        @if ($report === 'overview' && $overviewAnalytics)
            @include('admin.reports.partials.overview')
        @elseif ($report === 'overview')
            <section class="report-kpis report-kpis-overview">
                <article class="fcard"><span>{{ __('Shipments created') }}</span><strong>{{ number_format($stats['shipments']) }}</strong></article>
                <article class="fcard"><span>{{ __('Clients with shipments') }}</span><strong>{{ number_format($stats['clients']) }}</strong>
                </article>
                <article class="fcard"><span>{{ __('Ongoing transactions') }}</span><strong>{{ number_format($stats['ongoing']) }}</strong></article>
                <article class="fcard"><span>{{ __('Total billed') }}</span><strong>@money($stats['billed'])</strong></article>
                <article class="fcard"><span>{{ __('Verified payments') }}</span><strong>@money($stats['paid'])</strong><small>{{ __('Verified entries only') }}</small>
                </article>
                <article class="fcard"><span>{{ __('Outstanding balance') }}</span><strong>@money($stats['balance'])</strong><small>{{ __('Total billed less verified payments') }}</small></article>
            </section>
            <div class="report-charts">
                <section class="fcard report-chart">
                    <header>
                        <h2>{{ __('Shipments by stage') }}</h2><a
                            href="{{ route('admin.reports', ['report' => 'shipments', 'from' => $from, 'to' => $to]) }}">{{ __('View records') }}</a>
                    </header>
                    @if (!$chartA)
                    <p class="report-empty">{{ __('No shipment records in this period.') }}</p>@else<div class="report-canvas-wrap"><canvas role="img"
                                id="overview-stage" aria-label="{{ __('Shipments by stage') }}"></canvas></div>
                    @endif
                </section>
                <section class="fcard report-chart">
                    <header>
                        <h2>{{ __('Shipment activity by date') }}</h2><a
                            href="{{ route('admin.reports', ['report' => 'shipments', 'from' => $from, 'to' => $to]) }}">{{ __('View records') }}</a>
                    </header>
                    @if (!$chartB)
                    <p class="report-empty">{{ __('No shipment records in this period.') }}</p>@else<div class="report-canvas-wrap"><canvas role="img"
                                id="overview-daily" aria-label="{{ __('Shipment activity by date') }}"></canvas></div>
                    @endif
                </section>
            </div>
            <section class="fcard report-attention">
                <h2>{{ __('Operational attention') }}</h2>
                <div><span>{{ __('Unpaid bills') }}</span><strong>{{ number_format($stats['unpaid']) }}</strong><a
                        href="{{ route('admin.reports', ['report' => 'billing', 'filter' => 'unpaid', 'from' => $from, 'to' => $to]) }}">{{ __('View bills') }}</a></div>
                <div><span>{{ __('Payments pending verification') }}</span><strong>{{ number_format($stats['verify']) }}</strong><a
                        href="{{ route('billing.index', ['view' => 'review']) }}">{{ __('View payments') }}</a></div>
            </section>
        @else
            @if ($report === 'billing' && $analytics)
                @include('admin.reports.partials.billing')
            @elseif ($report === 'shipments' && $shipmentAnalytics)
                @include('admin.reports.partials.shipments')
            @elseif ($report === 'clients' && $clientAnalytics)
                @include('admin.reports.partials.clients')
            @elseif ($report === 'transactions' && $transactionAnalytics)
                @include('admin.reports.partials.transactions')
            @elseif ($report === 'activity' && $activityAnalytics)
                @include('admin.reports.partials.activity')
            @else
            @php($unit = ['shipments' => 'shipments', 'clients' => 'clients', 'transactions' => 'transactions', 'billing' => 'bills'][$report] ?? 'records')
            @php($cells = count($stats) + 1 + ($report === 'billing' ? 1 : 0))
            <dl class="fcard report-summary" style="--summary-cols: {{ $cells > 6 ? (int) ceil($cells / 2) : $cells }}">
                <div class="report-summary-total">
                    <dt>{{ __('Total') }} {{ $unit }}</dt>
                    <dd>{{ number_format((int) collect($stats)->sum('value')) }}</dd>
                </div>
                @foreach ($stats as $point)
                    <div>
                        <dt>{{ ucfirst((string) $point['label']) }}</dt>
                        <dd>{{ number_format((int) $point['value']) }}</dd>
                    </div>
                @endforeach
                @if ($report === 'billing')
                    <div>
                        <dt>{{ __('Payments pending verification') }}</dt>
                        <dd>{{ number_format((int) (collect($chartB)->firstWhere('label', 'pending')['value'] ?? 0)) }}</dd>
                    </div>
                @endif
            </dl>
            <div class="report-charts report-charts-compact">
                <section class="fcard report-chart">
                    <header>
                        <h2>{{ $report === 'billing' ? __('Bill statuses') : ($report === 'clients' ? __('Client status') : __('Records by type')) }}
                        </h2>
                    </header>
                    @if (!$stats)
                        <p class="report-empty">{{ __('No matching records.') }}</p>
                    @else
                        <div class="report-canvas-wrap{{ $report === 'activity' ? ' report-canvas-horizontal' : '' }}"
                            style="--report-chart-rows: {{ count($stats) }}">
                            <canvas role="img" id="report-status"
                                aria-label="{{ $report === 'activity' ? __('Activity records by type') : ($report === 'clients' ? __('Clients by status') : ($report === 'shipments' ? __('Shipments by status') : ($report === 'billing' ? __('Bills by status') : __('Transactions by status')))) }}"></canvas>
                        </div>
                    @endif
                </section>
                @if ($report === 'billing')
                    <section class="fcard report-chart">
                        <header>
                            <h2>{{ __('Payment verification') }}</h2>
                        </header>
                        @if (!$chartB)
                            <p class="report-empty">{{ __('No payments in this period.') }}</p>
                        @else
                            <div class="report-canvas-wrap">
                                <canvas role="img" id="report-verification" aria-label="{{ __('Payment verification status') }}"></canvas>
                            </div>
                        @endif
                    </section>
                @else
                    <section class="fcard report-chart">
                        <header>
                            <h2>{{ __('Record volume') }}</h2>
                        </header>
                        @if (!$chartA)
                            <p class="report-empty">{{ __('No records in this period.') }}</p>
                        @else
                            <div class="report-canvas-wrap">
                                <canvas role="img" id="report-daily" aria-label="{{ __('Daily report volume') }}"></canvas>
                            </div>
                        @endif
                    </section>
                @endif
            </div>
            @endif
            <section class="fcard report-records">
                <header>
                    <div>
                        <h2>{{ __('Filtered records') }}</h2>
                        <p>{{ number_format($total) }} {{ __('records · select a reference to open it') }}</p>
                    </div>
                </header>
                <div class="report-table-wrap">
                    <table class="report-table">
                        <thead>
                            <tr>
                                @if ($report === 'shipments')
                                    <th>{{ __('Shipment Reference') }}</th>
                                    <th>{{ __('Client') }}</th>
                                    <th>{{ __('Shipment Date') }}</th>
                                    <th>{{ __('Type') }}</th>
                                    <th>{{ __('Mode') }}</th>
                                    <th>{{ __('Current Status') }}</th>
                                    <th>{{ __('Assigned Staff') }}</th>
                                    <th>{{ __('ETA') }}</th>
                                @elseif ($report === 'clients')
                                    <th>{{ __('Client') }}</th>
                                    <th>{{ __('Contact') }}</th>
                                    <th>{{ __('Email') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Created') }}</th>
                                    <th class="num">{{ __('Shipments in scope') }}</th>
                                @elseif ($report === 'transactions')
                                    <th>{{ __('Transaction ID') }}</th>
                                    <th>{{ __('Client') }}</th>
                                    <th>{{ __('Shipment') }}</th>
                                    <th>{{ __('Linked Bill') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Created') }}</th>
                                    <th>{{ __('Completed') }}</th>
                                @elseif ($report === 'billing')
                                    <th>{{ __('Bill No.') }}</th>
                                    <th>{{ __('Client') }}</th>
                                    <th>{{ __('Shipment') }}</th>
                                    <th>{{ __('Due Date') }}</th>
                                    <th class="num">{{ __('Total') }}</th>
                                    <th class="num">{{ __('Verified Paid') }}</th>
                                    <th class="num">{{ __('Balance') }}</th>
                                    <th>{{ __('Status') }}</th>
                                @else
                                    <th>{{ __('Date / Time') }}</th>
                                    <th>{{ __('Activity Type') }}</th>
                                    <th>{{ __('Description') }}</th>
                                    <th>{{ __('User') }}</th>
                                    <th>{{ __('Role') }}</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody id="reportRows" data-more-phone="8">
                            @forelse ($rows as $row)
                                <tr>
                                    @if ($report === 'shipments')
                                        <td><a href="{{ route('shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a></td>
                                        <td>{{ $row->client_name }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($row->shipment_date)->translatedFormat('M d, Y') }}</td>
                                        <td>{{ ucfirst($row->transaction_type) }}</td>
                                        <td>{{ ucfirst($row->mode) }}</td>
                                        <td>{{ __((string) ($row->current_status)) }}</td>
                                        <td>{{ $row->staff_name ?: __('Unassigned') }}</td>
                                        <td>{{ $row->eta_date ? \Illuminate\Support\Carbon::parse($row->eta_date)->translatedFormat('M d, Y') : '—' }}
                                        </td>
                                    @elseif ($report === 'clients')
                                        <td>{{ $row->client_name }}</td>
                                        <td>{{ $row->contact_person ?: '—' }}</td>
                                        <td>{{ $row->email ?: '—' }}</td>
                                        <td>{{ ucfirst($row->status) }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($row->created_date)->translatedFormat('M d, Y') }}</td>
                                        <td class="num">{{ (int) $row->shipment_count }}</td>
                                    @elseif ($report === 'transactions')
                                        <td><a
                                                href="{{ route('transactions.index', ['view' => 'detail', 'id' => $row->transaction_id]) }}">{{ __('TXN') }}-{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y') }}-{{ str_pad((string) $row->transaction_id, 4, '0', STR_PAD_LEFT) }}</a>
                                        </td>
                                        <td>{{ $row->client_name }}</td>
                                        <td><a href="{{ route('shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a></td>
                                        <td>@if ($row->billing_id)<a href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ $row->billing_no }}</a>@else — @endif</td>
                                        <td>{{ ucfirst($row->status) }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($row->created_date)->translatedFormat('M d, Y') }}</td>
                                        <td>{{ $row->completed_date ? \Illuminate\Support\Carbon::parse($row->completed_date)->translatedFormat('M d, Y') : '—' }}
                                        </td>
                                    @elseif ($report === 'billing')
                                        <td><a
                                                href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ $row->billing_no }}</a>
                                        </td>
                                        <td>{{ $row->client_name }}</td>
                                        <td>{{ $row->reference_no }}</td>
                                        <td>{{ $row->due_date ? \Illuminate\Support\Carbon::parse($row->due_date)->translatedFormat('M d, Y') : '—' }}
                                        </td>
                                        <td class="num">@money((float) $row->total_amount)</td>
                                        <td class="num">@money((float) $row->verified_paid)</td>
                                        <td class="num">@money((float) $row->balance)</td>
                                        <td>{{ ucfirst($row->payment_status) }}</td>
                                    @else<td>{{ \Illuminate\Support\Carbon::parse($row->created_at)->translatedFormat('M d, Y · g:i A') }}</td>
                                        <td>{{ __((string) ($row->activity_type)) }}</td>
                                        <td>{{ $row->description }}</td>
                                        <td>{{ $row->actor }}</td>
                                        <td>{{ ucfirst($row->actor_role) }}</td>
                                    @endif
                                </tr>
                            @empty<tr>
                                    <td colspan="9" class="report-empty">{{ __('No records match these filters.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <footer class="report-pager"><span>{{ __('Showing') }} {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} {{ __('of') }}
                        {{ number_format($total) }}</span>
                    <nav aria-label="{{ __('Report pages') }}">
                        @if ($rows->currentPage() > 1)
                            <a href="{{ $rows->previousPageUrl() }}">{{ __('Previous') }}</a>
                        @endif
                        <span>
                            {{ __('Page') }} {{ $rows->currentPage() }} {{ __('of') }} {{ $rows->lastPage() }}</span>
                        @if ($rows->hasMorePages())
                            <a href="{{ $rows->nextPageUrl() }}">{{ __('Next') }}</a>
                        @endif
                    </nav>
                </footer>
            </section>
        @endif
        </div>
    </div>
</x-app-layout>

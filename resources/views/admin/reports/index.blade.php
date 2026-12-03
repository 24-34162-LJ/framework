{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/index.blade.php
    Feature: Admin - Reports
    Purpose: Admin reports page.
--}}

<x-app-layout :title="$labels[$report]" active="reports">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=10" rel="stylesheet">
        <link href="{{ asset('assets/css/reports.css') }}?v=13" rel="stylesheet">
        <link href="{{ asset('assets/css/client_picker.css') }}?v=1" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/client_picker.js') }}?v=1" defer></script>
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const palette = ['#395886', '#38a6a0', '#f0a33a', '#8b78c6', '#e16b6b', '#6b9b54', '#576782', '#c477a8'];
                const isActivity = @json($report === 'activity');
                const POLL_MS = 15000;
                const IDLE_STOP_MS = 30 * 60 * 1000; // stop after 30 min without activity so the session can still time out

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
                const buildChart = (canvas, canvasId, chart, animate) => {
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

                // ---- Live refresh: re-fetch this same URL (same filters) and swap #report-live if it changed.
                const dot = document.getElementById('reportLiveDot');
                const text = document.getElementById('reportLiveText');
                const toggle = document.getElementById('reportLiveToggle');
                let paused = false, stopped = false, busy = false, lastUpdate = Date.now(), lastActivity = Date.now();
                ['mousemove', 'keydown', 'scroll', 'click', 'touchstart'].forEach((ev) =>
                    window.addEventListener(ev, () => { lastActivity = Date.now(); if (stopped) { stopped = false; refresh(); } }, { passive: true }));

                const setStatus = () => {
                    const secs = Math.round((Date.now() - lastUpdate) / 1000);
                    const ago = secs < 5 ? 'just now' : (secs < 60 ? secs + 's ago' : Math.round(secs / 60) + 'm ago');
                    const off = paused || stopped;
                    dot.classList.toggle('is-off', off);
                    text.textContent = (paused ? 'Paused' : (stopped ? 'Live paused (idle)' : 'Live')) + ' · updated ' + ago;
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
                        const exp = doc.getElementById('reportExport');
                        if (exp) document.getElementById('reportExport').href = exp.getAttribute('href');
                    }
                    lastUpdate = Date.now();
                    return true;
                };

                const refresh = async () => {
                    if (busy || paused || document.hidden) return;
                    if (Date.now() - lastActivity > IDLE_STOP_MS) { stopped = true; setStatus(); return; }
                    busy = true;
                    try {
                        if (!(await load(window.location.href))) { stopped = true; text.textContent = 'Live updates stopped. Reload the page.'; dot.classList.add('is-off'); return; }
                    } catch (e) {
                        /* network blip: try again next tick */
                    } finally {
                        busy = false;
                        if (!stopped || text.textContent.indexOf('Reload') === -1) setStatus();
                    }
                };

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
                    if (!paused) refresh(); else setStatus();
                });
                document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
                setInterval(refresh, POLL_MS);
                setInterval(setStatus, 5000);
            });
        </script>
    @endpush
    <div class="page report-page">
        <header class="page-head">
            <div>
                <h1>{{ $labels[$report] }}</h1>
                <p class="report-live-status" aria-live="polite">
                    <span class="report-live-dot" id="reportLiveDot" aria-hidden="true"></span>
                    <span id="reportLiveText">Live · updated just now</span>
                    <button type="button" class="report-live-toggle" id="reportLiveToggle" aria-pressed="false">Pause</button>
                </p>
            </div><a class="btn btn-primary" id="reportExport" data-export href="{{ route('admin.reports', array_merge(request()->query(), ['export' => 'csv'])) }}">Export
                CSV</a>
        </header>
        <nav class="report-tabs" id="reportTabs" aria-label="Report categories">
            <a class="{{ $report === 'overview' ? 'active' : '' }}"
                href="{{ route('admin.reports', ['from' => $from, 'to' => $to]) }}">Overview</a>
            @foreach ($tabs as $key => $label)
                <a class="{{ $report === $key ? 'active' : '' }}"
                    href="{{ route('admin.reports', ['report' => $key, 'from' => $from, 'to' => $to]) }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('admin.forecasting') }}">Forecasting</a>
        </nav>
        <form class="fcard report-filters" id="reportFilters" method="get" action="{{ route('admin.reports') }}">
            <input type="hidden" name="report" value="{{ $report }}">
            <label><span>Date from</span>
                <input type="date" name="from" value="{{ $from }}"></label>
            <label><span>Date to</span>
                <input type="date" name="to" value="{{ $to }}"></label>
            @if ($report !== 'activity')
                <label><span>Client</span>
                    <select name="client_id">
                        <option value="">All clients</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->client_id }}" @selected($clientId === $client->client_id)>{{ $client->client_name }}</option>
                        @endforeach
                    </select></label>@endif @if ($report !== 'overview')
                    <label><span>{{ $report === 'clients' ? 'Client status' : ($report === 'billing' ? 'Bill status' : ($report === 'activity' ? 'Activity type' : 'Status')) }}</span>
                        <select name="filter">
                            <option value="">All {{ $report === 'activity' ? 'types' : 'statuses' }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status['value'] }}" @selected($filter === $status['value'])>{{ $status['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="report-query">
                        <span>Search</span>
                        <input data-suggest="shipment,client,bill" name="q" value="{{ $search }}" placeholder="Reference, client or record"></label>
                @endif
                <button class="btn btn-primary" type="submit">Apply Filters</button>
                <a class="btn btn-secondary" href="{{ route('admin.reports', $report === 'overview' ? [] : ['report' => $report]) }}">Clear
                    Filters</a>
                <small id="reportApplied">Applied: {{ \Illuminate\Support\Carbon::parse($from)->format('M d, Y') }} –
                    {{ \Illuminate\Support\Carbon::parse($to)->format('M d, Y') }} · {{ $scopeLabel }}</small>
        </form>

        {{-- Everything below is re-fetched every 15 seconds and swapped in place (live data). --}}
        <div id="report-live" data-charts="{{ json_encode($chartPayload) }}">
        @if ($report === 'overview')
            <section class="report-kpis report-kpis-overview">
                <article class="fcard"><span>Shipments created</span><strong>{{ number_format($stats['shipments']) }}</strong></article>
                <article class="fcard"><span>Clients with shipments</span><strong>{{ number_format($stats['clients']) }}</strong>
                </article>
                <article class="fcard"><span>Ongoing transactions</span><strong>{{ number_format($stats['ongoing']) }}</strong></article>
                <article class="fcard"><span>Total billed</span><strong>₱{{ number_format($stats['billed'], 2) }}</strong></article>
                <article class="fcard"><span>Verified
                        payments</span><strong>₱{{ number_format($stats['paid'], 2) }}</strong><small>Verified entries only</small>
                </article>
                <article class="fcard"><span>Outstanding
                        balance</span><strong>₱{{ number_format($stats['balance'], 2) }}</strong><small>Total billed less verified
                        payments</small></article>
            </section>
            <div class="report-charts">
                <section class="fcard report-chart">
                    <header>
                        <h2>Shipments by stage</h2><a
                            href="{{ route('admin.reports', ['report' => 'shipments', 'from' => $from, 'to' => $to]) }}">View records</a>
                    </header>
                    @if (!$chartA)
                    <p class="report-empty">No shipment records in this period.</p>@else<div class="report-canvas-wrap"><canvas role="img"
                                id="overview-stage" aria-label="Shipments by stage"></canvas></div>
                    @endif
                </section>
                <section class="fcard report-chart">
                    <header>
                        <h2>Shipment activity by date</h2><a
                            href="{{ route('admin.reports', ['report' => 'shipments', 'from' => $from, 'to' => $to]) }}">View records</a>
                    </header>
                    @if (!$chartB)
                    <p class="report-empty">No shipment records in this period.</p>@else<div class="report-canvas-wrap"><canvas role="img"
                                id="overview-daily" aria-label="Shipment activity by date"></canvas></div>
                    @endif
                </section>
            </div>
            <section class="fcard report-attention">
                <h2>Operational attention</h2>
                <div><span>Unpaid bills</span><strong>{{ number_format($stats['unpaid']) }}</strong><a
                        href="{{ route('admin.reports', ['report' => 'billing', 'filter' => 'unpaid', 'from' => $from, 'to' => $to]) }}">View
                        bills</a></div>
                <div><span>Payments pending verification</span><strong>{{ number_format($stats['verify']) }}</strong><a
                        href="{{ route('billing.index', ['view' => 'review']) }}">View payments</a></div>
            </section>
        @else
            @php($unit = ['shipments' => 'shipments', 'clients' => 'clients', 'transactions' => 'transactions', 'billing' => 'bills'][$report] ?? 'records')
            @php($cells = count($stats) + 1 + ($report === 'billing' ? 1 : 0))
            <dl class="fcard report-summary" style="--summary-cols: {{ $cells > 6 ? (int) ceil($cells / 2) : $cells }}">
                <div class="report-summary-total">
                    <dt>Total {{ $unit }}</dt>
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
                        <dt>Payments pending verification</dt>
                        <dd>{{ number_format((int) (collect($chartB)->firstWhere('label', 'pending')['value'] ?? 0)) }}</dd>
                    </div>
                @endif
            </dl>
            <div class="report-charts report-charts-compact">
                <section class="fcard report-chart">
                    <header>
                        <h2>{{ $report === 'billing' ? 'Bill statuses' : ($report === 'clients' ? 'Client status' : 'Records by type') }}
                        </h2>
                    </header>
                    @if (!$stats)
                        <p class="report-empty">No matching records.</p>
                    @else
                        <div class="report-canvas-wrap{{ $report === 'activity' ? ' report-canvas-horizontal' : '' }}"
                            style="--report-chart-rows: {{ count($stats) }}">
                            <canvas role="img" id="report-status"
                                aria-label="{{ $report === 'activity' ? 'Activity records by type' : ($report === 'clients' ? 'Clients by status' : ($report === 'shipments' ? 'Shipments by status' : ($report === 'billing' ? 'Bills by status' : 'Transactions by status'))) }}"></canvas>
                        </div>
                    @endif
                </section>
                @if ($report === 'billing')
                    <section class="fcard report-chart">
                        <header>
                            <h2>Payment verification</h2>
                        </header>
                        @if (!$chartB)
                            <p class="report-empty">No payments in this period.</p>
                        @else
                            <div class="report-canvas-wrap">
                                <canvas role="img" id="report-verification" aria-label="Payment verification status"></canvas>
                            </div>
                        @endif
                    </section>
                @else
                    <section class="fcard report-chart">
                        <header>
                            <h2>Record volume</h2>
                        </header>
                        @if (!$chartA)
                            <p class="report-empty">No records in this period.</p>
                        @else
                            <div class="report-canvas-wrap">
                                <canvas role="img" id="report-daily" aria-label="Daily report volume"></canvas>
                            </div>
                        @endif
                    </section>
                @endif
            </div>
            <section class="fcard report-records">
                <header>
                    <div>
                        <h2>Filtered records</h2>
                        <p>{{ number_format($total) }} records · select a reference to open it</p>
                    </div>
                </header>
                <div class="report-table-wrap">
                    <table class="report-table">
                        <thead>
                            <tr>
                                @if ($report === 'shipments')
                                    <th>Shipment Reference</th>
                                    <th>Client</th>
                                    <th>Shipment Date</th>
                                    <th>Type</th>
                                    <th>Mode</th>
                                    <th>Current Status</th>
                                    <th>Assigned Staff</th>
                                    <th>ETA</th>
                                @elseif ($report === 'clients')
                                    <th>Client</th>
                                    <th>Contact</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th class="num">Shipments in scope</th>
                                @elseif ($report === 'transactions')
                                    <th>Transaction ID</th>
                                    <th>Client</th>
                                    <th>Shipment</th>
                                    <th>Linked Bill</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Completed</th>
                                @elseif ($report === 'billing')
                                    <th>Bill No.</th>
                                    <th>Client</th>
                                    <th>Shipment</th>
                                    <th>Due Date</th>
                                    <th class="num">Total</th>
                                    <th class="num">Verified Paid</th>
                                    <th class="num">Balance</th>
                                    <th>Status</th>
                                @else
                                    <th>Date / Time</th>
                                    <th>Activity Type</th>
                                    <th>Description</th>
                                    <th>User</th>
                                    <th>Role</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody id="reportRows" data-more-phone="8">
                            @forelse ($rows as $row)
                                <tr>
                                    @if ($report === 'shipments')
                                        <td><a href="{{ route('shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a></td>
                                        <td>{{ $row->client_name }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($row->shipment_date)->format('M d, Y') }}</td>
                                        <td>{{ ucfirst($row->transaction_type) }}</td>
                                        <td>{{ ucfirst($row->mode) }}</td>
                                        <td>{{ $row->current_status }}</td>
                                        <td>{{ $row->staff_name ?: 'Unassigned' }}</td>
                                        <td>{{ $row->eta_date ? \Illuminate\Support\Carbon::parse($row->eta_date)->format('M d, Y') : '—' }}
                                        </td>
                                    @elseif ($report === 'clients')
                                        <td>{{ $row->client_name }}</td>
                                        <td>{{ $row->contact_person ?: '—' }}</td>
                                        <td>{{ $row->email ?: '—' }}</td>
                                        <td>{{ ucfirst($row->status) }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($row->created_date)->format('M d, Y') }}</td>
                                        <td class="num">{{ (int) $row->shipment_count }}</td>
                                    @elseif ($report === 'transactions')
                                        <td><a
                                                href="{{ route('transactions.index', ['view' => 'detail', 'id' => $row->transaction_id]) }}">TXN-{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y') }}-{{ str_pad((string) $row->transaction_id, 4, '0', STR_PAD_LEFT) }}</a>
                                        </td>
                                        <td>{{ $row->client_name }}</td>
                                        <td><a href="{{ route('shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a></td>
                                        <td>@if ($row->billing_id)<a href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ $row->billing_no }}</a>@else — @endif</td>
                                        <td>{{ ucfirst($row->status) }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($row->created_date)->format('M d, Y') }}</td>
                                        <td>{{ $row->completed_date ? \Illuminate\Support\Carbon::parse($row->completed_date)->format('M d, Y') : '—' }}
                                        </td>
                                    @elseif ($report === 'billing')
                                        <td><a
                                                href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ $row->billing_no }}</a>
                                        </td>
                                        <td>{{ $row->client_name }}</td>
                                        <td>{{ $row->reference_no }}</td>
                                        <td>{{ $row->due_date ? \Illuminate\Support\Carbon::parse($row->due_date)->format('M d, Y') : '—' }}
                                        </td>
                                        <td class="num">₱{{ number_format((float) $row->total_amount, 2) }}</td>
                                        <td class="num">₱{{ number_format((float) $row->verified_paid, 2) }}</td>
                                        <td class="num">₱{{ number_format((float) $row->balance, 2) }}</td>
                                        <td>{{ ucfirst($row->payment_status) }}</td>
                                    @else<td>{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('M d, Y · g:i A') }}</td>
                                        <td>{{ $row->activity_type }}</td>
                                        <td>{{ $row->description }}</td>
                                        <td>{{ $row->actor }}</td>
                                        <td>{{ ucfirst($row->actor_role) }}</td>
                                    @endif
                                </tr>
                            @empty<tr>
                                    <td colspan="9" class="report-empty">No records match these filters.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <footer class="report-pager"><span>Showing {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} of
                        {{ number_format($total) }}</span>
                    <nav aria-label="Report pages">
                        @if ($rows->currentPage() > 1)
                            <a href="{{ $rows->previousPageUrl() }}">Previous</a>
                        @endif
                        <span>
                            Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
                        @if ($rows->hasMorePages())
                            <a href="{{ $rows->nextPageUrl() }}">Next</a>
                        @endif
                    </nav>
                </footer>
            </section>
        @endif
        </div>
    </div>
</x-app-layout>

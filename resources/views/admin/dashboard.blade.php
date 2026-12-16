{{--
    FILE PURPOSE
    File   : resources/views/admin/dashboard.blade.php
    Feature: Admin - Dashboard
    Purpose: Admin dashboard page.
--}}

<x-app-layout title="{{ __('Admin Dashboard') }}" active="dashboard" :search-action="'/operations/search.php'" search-placeholder="{{ __('Search records or users') }}" legacy-dashboard>
    @push('styles')
        <link href="{{ asset('assets/css/admin.css') }}?v=13" rel="stylesheet">
        <style>
            .fc-card {
                margin-bottom: 20px;
            }

            .fc-card .card-head {
                flex-wrap: wrap;
                gap: 12px;
                align-items: center;
            }

            .fc-card .card-head .muted {
                display: block;
                margin-top: 3px;
            }

            .fc-controls {
                display: flex;
                gap: 16px;
                flex-wrap: wrap;
            }

            .fc-switch {
                display: flex;
                gap: 8px;
                flex-wrap: wrap;
            }

            .fc-msg {
                margin: 0;
                color: var(--muted);
                font-size: 14px;
                line-height: 1.5;
            }

            .fc-headline {
                margin-bottom: 10px;
                color: #14284b;
            }

            .fc-up {
                color: #2f855a;
                font-weight: 600;
            }

            .fc-down {
                color: #c53030;
                font-weight: 600;
            }

            .fc-error {
                color: #c53030;
            }

            .fc-table-wrap {
                overflow-x: auto;
            }

            .fc-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 14px;
            }

            .fc-table th {
                background: #eef2f9;
                color: #4f5f78;
                font-weight: 600;
                font-size: 13px;
                text-align: left;
                padding: 11px 16px;
                white-space: nowrap;
            }

            .fc-table th:first-child {
                border-radius: 8px 0 0 8px;
            }

            .fc-table th:last-child {
                border-radius: 0 8px 8px 0;
            }

            .fc-table td {
                padding: 13px 16px;
                border-bottom: 1px solid #e6ebf3;
                color: #1d2d4a;
            }

            .fc-table tr:last-child td {
                border-bottom: 0;
            }

            /* Phones: drop the 3-month average so customer, forecast and trend fit without sideways scrolling */
            @media (max-width: 640px) {
                .fc-table th:nth-child(2),
                .fc-table td:nth-child(2) {
                    display: none;
                }
                .fc-table th,
                .fc-table td {
                    padding: 10px 8px;
                }
                .fc-table th {
                    white-space: normal;
                }
            }

            .fc-table .num {
                text-align: right;
                font-variant-numeric: tabular-nums;
            }

            .fc-foot {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                gap: 8px 16px;
                margin: 12px 0 0;
                color: var(--color-muted);
                font-size: 13px;
            }

            .fc-trend.low {
                color: var(--color-muted);
                font-weight: 400;
            }

            .fc-trend {
                font-weight: 600;
                white-space: nowrap;
            }

            .fc-trend.up {
                color: #2f855a;
            }

            .fc-trend.down {
                color: #c53030;
            }

            .fc-trend.steady {
                color: #4f5f78;
            }
        </style>
    @endpush
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" defer></script>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                let live = document.getElementById('dash-live');
                const drawTrend = (animate) => {
                    const trendCanvas = document.getElementById('shipmentTrendChart');
                    if (!trendCanvas || !window.Chart || !live) return;
                    let shipmentTrend;
                    try { shipmentTrend = JSON.parse(live.dataset.trend || '{}'); } catch (e) { return; }
                    Chart.getChart(trendCanvas)?.destroy();
                    buildTrend(trendCanvas, shipmentTrend, animate);
                };
                const buildTrend = (trendCanvas, shipmentTrend, animate) => new Chart(trendCanvas, {
                    type: 'line',
                    data: {
                        labels: shipmentTrend.labels,
                        datasets: [{
                            label: 'Shipments',
                            data: shipmentTrend.values,
                            borderColor: '#395886',
                            backgroundColor: 'rgba(73,112,171, 0.14)',
                            borderWidth: 3,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#395886',
                            fill: true,
                            tension: 0.3
                        }]
                    },
                    options: {
                        animation: animate ? undefined : false,
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            intersect: false,
                            mode: 'index'
                        },
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            x: {
                                grid: {
                                    display: false
                                }
                            },
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0
                                },
                                title: {
                                    display: true,
                                    text: 'Shipments'
                                }
                            }
                        }
                    }
                });
                drawTrend(true);
                if (!live) return;

                // ---- Live refresh: LivePoll asks a small cached version code; the page is
                // re-downloaded only when that code changes (same approach as Admin > Reports).
                let known = @json(\App\Http\Controllers\Admin\LiveVersionController::current());
                let seq = 0;

                const load = async (url, animate) => {
                    const mine = ++seq;
                    const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', credentials: 'same-origin' });
                    const html = await res.text();
                    if (mine !== seq) return true;
                    const next = new DOMParser().parseFromString(html, 'text/html').getElementById('dash-live');
                    if (!res.ok || !next) return false;
                    if (next.innerHTML !== live.innerHTML || next.dataset.trend !== live.dataset.trend) {
                        live.replaceWith(next);
                        live = next;
                        drawTrend(animate);
                    }
                    return true;
                };
                LivePoll.start({
                    url: @json(route('admin.live.version')),
                    every: 15000,
                    onData: (data) => {
                        if (!data.version || data.version === known) return false;
                        // Remember the new version only once the page part is in; a failed download is
                        // retried on the next check instead of being skipped.
                        const next = data.version;
                        load(window.location.href, false).then((ok) => { if (ok) known = next; }).catch(() => {});
                        return true;
                    },
                });
            });
        </script>
        <script src="{{ asset('assets/js/admin.js') }}?v=2" defer></script>
    @endpush

    <div class="admin-dashboard">
        {{-- Customer volume forecast - see ForecastingController --}}
        <section class="card fc-card" aria-label="{{ __('Customer volume forecast') }}">
            <div class="card-head">
                <div>
                    <h2>{{ __('Forecast for :period', ['period' => $forecast['nextMonth']]) }}</h2><span
                        class="muted">{{ __('Predicted shipments per customer (machine learning model)') }}</span>
                </div>
                <div class="fc-controls">
                    <a class="btn" href="{{ route('admin.forecasting') }}">{{ __('View chart') }}</a>
                </div>
            </div>
            @if (!$forecast['ml'])
                <p class="fc-msg">{{ __('No machine learning forecast yet. start-app.bat makes it, or run: php artisan forecast:ml') }}</p>
            @elseif (!$forecast['rows'])
                <p class="fc-msg">{{ __('Not enough history yet. A customer needs 6 shipments over at least 3 months.') }}@if ($forecast['skipped'])
                        {{ trans_choice('Collecting data for :count customer.|Collecting data for :count customers.', count($forecast['skipped'])) }}
                    @endif</p>
            @else
                @if ($t = $forecast['total'] ?? null)
                    {{-- Company total next month, trend arrow and customers slowing down. --}}
                    <p class="fc-msg fc-headline">
                        <strong>{{ __(':month forecast: about :n shipments', ['month' => $forecast['nextMonth'], 'n' => round($t['next'])]) }}</strong>
                        @if ($t['trend'] === 'up')
                            <span class="fc-up">▲ {{ $t['change'] }}%</span>
                        @elseif ($t['trend'] === 'down')
                            <span class="fc-down">▼ {{ abs($t['change']) }}%</span>
                        @endif
                        @if ($t['containers'])
                            · {{ __('plan around :n truck trips', ['n' => $t['containers']]) }}
                        @endif
                        @if (count($forecast['movers']['down']))
                            · <span class="fc-down">{{ __('Slowing down') }}: {{ collect($forecast['movers']['down'])->pluck('name')->implode(', ') }}</span>
                        @endif
                    </p>
                @endif
                <div class="fc-table-wrap">
                    <table class="fc-table">
                        <thead>
                            <tr>
                                <th>{{ __('Customer') }}</th>
                                <th class="num">{{ __('Avg. last 3 months') }}</th>
                                <th class="num">{{ __('ML forecast') }}</th>
                                <th>
                                    {{ __('Trend') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_slice($forecast['rows'], 0, 5) as $r)
                                <tr>
                                    <td>{{ $r['name'] }}</td>
                                    <td class="num">{{ $r['recent_avg'] }}</td>
                                    <td class="num"><strong>{{ $r['next'] }}</strong></td>
                                    <td><span
                                            class="fc-trend {{ $r['trend'] }}">{{ __(['up' => '▲ Up', 'down' => '▼ Down', 'steady' => '● Steady', 'low' => 'Low volume'][$r['trend']]) }}
                                            @if ($r['trend'] !== 'low') {{ $r['change'] > 0 ? '+' : '' }}{{ $r['change'] }}% @endif</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="fc-foot">
                    <span>{{ trans_choice('Top :shown of :count customer by predicted shipments|Top :shown of :count customers by predicted shipments', count($forecast['rows']), ['shown' => min(5, count($forecast['rows']))]) }}</span>
                    @if (count($forecast['rows']) > 5)
                        <a class="link" href="{{ route('admin.forecasting') }}">{{ __('View all customers') }}</a>
                    @endif
                </p>
            @endif
        </section>

        {{-- The section below refreshes every 15 seconds. --}}
        <div id="dash-live" data-trend="{{ json_encode($shipmentTrend) }}">
        <section class="stats" aria-label="{{ __('System totals') }}">
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Total Users') }}</span><span aria-hidden="true">♙</span></div>
                <strong data-count="{{ $totalUsers }}">{{ number_format($totalUsers) }}</strong>

            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Total Shipments') }}</span><span aria-hidden="true">▣</span></div>
                <strong data-count="{{ $totalShipments }}">{{ number_format($totalShipments) }}</strong>

            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Ongoing Transactions') }}</span><span aria-hidden="true">⇄</span></div>
                <strong data-count="{{ $ongoingTransactions }}">{{ number_format($ongoingTransactions) }}</strong>

            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Outstanding Balances') }}</span><span aria-hidden="true">ⓘ</span></div>
                @php $outstandingText = \App\Support\Money::text($outstandingAmount); @endphp
                <strong class="stat-amount" style="--chars: {{ strlen($outstandingText) }}">{{ $outstandingText }}</strong>
                <small>{{ __('Billed minus payments received') }}</small>
            </article>
        </section>

        <section class="overview" aria-label="{{ __('Operational overview') }}">
            <article class="card">
                <div class="card-head">
                    <h2>{{ __('Shipment Overview') }}</h2><span class="muted">{{ __(':count shipments by status', ['count' => number_format($shipmentTotal)]) }}</span>
                </div>
                @forelse ($shipmentStatus as $status)
                    <div class="bar-row">
                        <span class="bar-label">{{ __($status['label']) }}</span>
                        <div class="bar-track" role="progressbar" aria-label="{{ __($status['label']) }}"
                            aria-valuenow="{{ $status['percentage'] }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="bar-fill {{ $status['class'] }}" data-width="{{ $status['percentage'] }}"></div>
                        </div>
                        <span class="bar-count">{{ number_format($status['count']) }}</span>
                    </div>
                @empty
                    <p class="muted">{{ __('No shipment stage groups are configured.') }}</p>
                @endforelse
            </article>

            <article class="card">
                <div class="card-head">
                    <h2>{{ __('Transaction Overview') }}</h2><span class="muted">{{ __(':count total', ['count' => number_format($transactionTotal)]) }}</span>
                </div>
                <div class="stack" role="img" aria-label="{{ __('Transaction status distribution') }}">
                    @foreach ($transactionStatus as $status)
                        <div class="{{ $status['class'] }}" style="width: {{ $status['percentage'] }}%"></div>
                    @endforeach
                </div>
                <ul class="legend">
                    @foreach ($transactionStatus as $status)
                        <li><i class="swatch {{ $status['class'] }}" aria-hidden="true"></i><span
                                class="legend-name">{{ __($status['label']) }}</span><b>{{ number_format($status['count']) }}</b><small>{{ $status['percentage'] }}%</small>
                        </li>
                    @endforeach
                </ul>
            </article>

            <article class="card">
                <div class="card-head">
                    <h2>{{ __('Quick Actions') }}</h2>
                </div>

                <div class="actions">
                    <a href="{{ url('/admin/users') }}" class="btn btn-primary">{{ __('Manage Users') }}</a>
                    <a href="{{ url('/admin/reports') }}" class="btn">{{ __('View Reports') }}</a>
                    <a href="{{ url('/admin/shipments') }}" class="btn">{{ __('View Shipments') }}</a>
                </div>
            </article>
        </section>

        <section class="card shipment-trend">
            <div class="card-head">
                <div>
                    <h2>{{ __('Shipments Created') }}</h2>
                    <p class="muted">{{ __('Monthly totals for the last 12 months') }}</p>
                </div>
            </div>
            <div class="shipment-trend-chart"><canvas id="shipmentTrendChart"
                    aria-label="{{ __('Shipments created per month over the last 12 months') }}"></canvas></div>
        </section>

        <section class="card dashboard-attention">
            <div class="card-head">
                <h2>{{ __('Needs Attention') }}</h2><a class="link" href="{{ url('/admin/shipments?arrival=attention') }}">{{ __('View shipments') }}</a>
            </div>
            <div class="attention-list">
                @forelse ($needsAttention as $item)
                    <a class="attention-row" href="{{ route('shipments.show', $item['shipment_id']) }}">
                        <span><strong>{{ $item['reference_no'] }}</strong><small>{{ __($item['current_status']) }}</small></span>
                        <span
                            class="attention-date {{ $item['is_overdue'] || ($item['storage']['started'] ?? false) ? 'is-overdue' : '' }}">{{ $item['is_overdue'] ? __('Delivery overdue') : (($item['storage'] ?? null) ? __($item['storage']['started'] ? 'Storage since :date' : 'Free storage ends :date', ['date' => $item['storage']['starts']->translatedFormat('M d')]) : __('ETA :date', ['date' => $item['eta_label'] ?? '—'])) }}</span>
                    </a>
                @empty
                    <p class="muted">{{ __('No upcoming arrivals or overdue deliveries.') }}</p>
                @endforelse
            </div>
        </section>

        <section class="card activity">
            <div class="card-head">
                <h2>{{ __('Recent Activity') }}</h2><a href="{{ url('/admin/activity') }}" class="link">{{ __('View all') }}</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Date & Time') }}</th>
                            <th>{{ __('Activity Type') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Performed By') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentActivity as $activity)
                            <tr>
                                <td data-label="{{ __('Date & Time') }}">{{ $activity['happened'] }}</td>
                                <td data-label="{{ __('Activity Type') }}"><span
                                        class="badge {{ $activity['badge_class'] }}">{{ __($activity['type']) }}</span></td>
                                <td data-label="{{ __('Description') }}">{{ $activity['description'] }}</td>
                                <td class="muted-cell" data-label="{{ __('Performed By') }}">{{ $activity['performed_by'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="muted-cell">{{ __('No activity recorded yet.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        </div>
    </div>
</x-app-layout>

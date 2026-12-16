{{--
    FILE PURPOSE
    File   : resources/views/admin/forecasting/index.blade.php
    Feature: Forecasting
    Purpose: Customer volume forecasting page with the machine learning model: plain-language summary,
             company total, containers and truck trips, model accuracy, biggest movers, chart (one
             customer or all), per-customer table, CSV export.
--}}

{{-- Data comes from App\Http\Controllers\Admin\ForecastingController. --}}
@php
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
<x-app-layout title="{{ __('Volume Forecasting') }}" active="reports">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/reports.css') }}?v=21" rel="stylesheet">
        <link href="{{ asset('assets/css/forecasting.css') }}?v=10" rel="stylesheet">
    @endpush
    @if ($chart)
        @push('scripts')
            <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js" defer></script>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const c = @json($chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                    if (!window.Chart) return;
                    const n = c.actual.length;
                    const empty = k => Array(Math.max(k, 0)).fill(null);
                    new Chart(document.getElementById('fc-chart'), {
                        type: 'bar',
                        data: {
                            labels: c.labels,
                            datasets: [{
                                    label: @json(__('Actual shipments')),
                                    data: [...c.actual, null],
                                    backgroundColor: '#395886',
                                    borderRadius: 3,
                                    maxBarThickness: 26
                                },
                                {
                                    label: @json(__('This month so far')),
                                    data: [...empty(n), c.mtd],
                                    backgroundColor: 'rgba(57,88,134,.35)',
                                    borderRadius: 3,
                                    maxBarThickness: 26
                                },
                                ...(c.ml === null ? [] : [{
                                    type: 'line',
                                    label: @json(__('ML model forecast')),
                                    data: [...empty(n - 1), c.actual[n - 1], c.ml],
                                    borderColor: '#c2410c',
                                    backgroundColor: '#c2410c',
                                    borderDash: [6, 4],
                                    pointStyle: 'rectRot',
                                    pointRadius: ctx => ctx.dataIndex === n ? 8 : 0,
                                    tension: 0
                                }]),
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { position: 'bottom' },
                                tooltip: { filter: i => i.raw !== null && !(i.datasetIndex === 2 && i.dataIndex === n - 1) }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: { precision: 0 },
                                    title: { display: true, text: @json(__('Shipments per month')) }
                                }
                            }
                        }
                    });
                });
            </script>
        @endpush
    @endif

    <div class="page report-page">
        <header class="page-head">
            <div>
                <h1>{{ __('Customer Volume Forecasting') }}</h1>
            </div>
        </header>
        <nav class="report-tabs" aria-label="{{ __('Report categories') }}">
            <a href="{{ route('admin.reports') }}">{{ __('Overview') }}</a>
            @foreach (['shipments' => 'Shipments', 'clients' => 'Clients', 'transactions' => 'Transactions', 'billing' => 'Billing & Payments', 'activity' => 'Activity'] as $key => $label)
                <a href="{{ route('admin.reports', ['report' => $key]) }}">{{ __((string) ($label)) }}</a>
            @endforeach
            <a class="active" href="{{ route('admin.forecasting') }}" aria-current="page">{{ __('Forecasting') }}</a>
        </nav>

        @if (! $ml)
            <section class="fcard">
                <p class="fc-headline">{{ __('No machine learning forecast for :month yet.', ['month' => $nextMonth]) }}</p>
                <p class="fc-note">{{ __('start-app.bat makes it when the system starts. To make it now, run: php artisan forecast:ml') }}</p>
            </section>
        @else
            <form class="fcard report-filters fc-filters" method="get" action="{{ route('admin.forecasting') }}">
                @if ($clients)
                    <label>
                        <span>{{ __('Show chart for') }}</span>
                        <select name="client_id" onchange="this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()">
                            <option value="0" @selected($selected === 0)>{{ __('All customers (company total)') }}</option>
                            @foreach ($clients as $id => $name)
                                <option value="{{ $id }}" @selected($selected === $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div class="fc-actions">
                    @if ($clients)
                        <noscript><button class="btn btn-primary" type="submit">{{ __('Update') }}</button></noscript>
                    @endif
                    <a class="btn btn-outline" href="{{ route('admin.forecasting.export') }}" download>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        {{ __('Export CSV') }}
                    </a>
                </div>
            </form>

            {{-- Plain-language summary for the owner. --}}
            <section class="fcard fc-summary" aria-labelledby="fc-summary-heading">
                <h2 id="fc-summary-heading" class="fc-sr">{{ __('Summary') }}</h2>
                <p class="fc-headline">
                    {!! __(':month forecast: about :n shipments', ['month' => e($nextMonth), 'n' => '<strong>'.(int) round($total['next']).'</strong>']) !!},
                    @if ($total['trend'] === 'up')
                        <span class="fc-trend up">{{ __('up :p%', ['p' => $total['change']]) }}</span>
                    @elseif ($total['trend'] === 'down')
                        <span class="fc-trend down">{{ __('down :p%', ['p' => abs($total['change'])]) }}</span>
                    @else
                        <span class="fc-trend steady">{{ __('about the same') }}</span>
                    @endif
                    {{ __('compared with the last 3 months.') }}
                    @if ($total['containers'])
                        {!! __('Plan around :n truck trips.', ['n' => '<strong>'.(int) $total['containers'].'</strong>']) !!}
                    @endif
                    @if (count($movers['down']))
                        {{ trans_choice(':count customer is slowing down.|:count customers are slowing down.', count($movers['down'])) }}
                    @endif
                </p>
            </section>

            <div class="fc-stats">
                <section class="fcard fc-stat fc-ml">
                    <h3>{{ __(':month forecast', ['month' => $nextMonth]) }}</h3>
                    <p class="fc-big">{{ round($total['next']) }}</p>
                    <p class="fc-note">{{ __('Machine learning model (:model)', ['model' => $ml['model']]) }} · {{ __('avg. last 3 months :n', ['n' => $fmt($total['recent_avg'])]) }}</p>
                </section>
                <section class="fcard fc-stat">
                    <h3>{{ __(':month so far', ['month' => $monthNow]) }}</h3>
                    <p class="fc-big">{{ $total['mtd'] }}</p>
                    <p class="fc-note">{{ __('Shipments created this month (not finished yet).') }}</p>
                </section>
                <section class="fcard fc-stat">
                    <h3>{{ __('Containers / truck trips') }}</h3>
                    @if ($total['containers'])
                        <p class="fc-big">{{ $total['containers'] }}</p>
                        <p class="fc-note">
                            @foreach ($total['mix'] as $size => $count){{ $count }} × {{ $size }}@if (! $loop->last) · @endif @endforeach
                            · {{ __('one container per truck trip') }}
                        </p>
                    @else
                        <p class="fc-big">–</p>
                        <p class="fc-note">{{ __('No container numbers recorded yet.') }}</p>
                    @endif
                </section>
                <section class="fcard fc-stat">
                    <h3>{{ __('Model accuracy') }}</h3>
                    @if (isset($ml['metrics']['MAE']))
                        <p class="fc-big">±{{ number_format((float) $ml['metrics']['MAE'], 2) }}</p>
                        <p class="fc-note">
                            {{ __('Average shipments off per customer per month in testing.') }}
                            @if (isset($ml['current']['MAE']) && $ml['current']['MAE'] > 0)
                                {{ __(':p% better than the old formula (±:b).', ['p' => round(100 * (1 - $ml['metrics']['MAE'] / $ml['current']['MAE'])), 'b' => number_format((float) $ml['current']['MAE'], 2)]) }}
                            @endif
                        </p>
                    @else
                        <p class="fc-big">–</p>
                    @endif
                </section>
            </div>

            @if (count($movers['up']) || count($movers['down']))
                <section class="fcard fc-movers" aria-labelledby="fc-movers-heading">
                    <h2 id="fc-movers-heading">{{ __('Customers to watch') }}</h2>
                    <div class="fc-movers-grid">
                        <div>
                            <h3 class="fc-trend down">{{ __('Slowing down') }}</h3>
                            @forelse ($movers['down'] as $r)
                                <p><a href="{{ route('admin.forecasting', ['client_id' => $r['id']]) }}">{{ $r['name'] }}</a>
                                    <span class="fc-trend down"><span aria-hidden="true">▼</span> {{ abs($r['change']) }}%</span>
                                    <small>{{ __(':a → :b a month', ['a' => $fmt($r['recent_avg']), 'b' => $fmt($r['next'])]) }}</small></p>
                            @empty
                                <p class="fc-note">{{ __('No customer is slowing down.') }}</p>
                            @endforelse
                        </div>
                        <div>
                            <h3 class="fc-trend up">{{ __('Growing') }}</h3>
                            @forelse ($movers['up'] as $r)
                                <p><a href="{{ route('admin.forecasting', ['client_id' => $r['id']]) }}">{{ $r['name'] }}</a>
                                    <span class="fc-trend up"><span aria-hidden="true">▲</span> {{ $r['change'] }}%</span>
                                    <small>{{ __(':a → :b a month', ['a' => $fmt($r['recent_avg']), 'b' => $fmt($r['next'])]) }}</small></p>
                            @empty
                                <p class="fc-note">{{ __('No customer is growing fast.') }}</p>
                            @endforelse
                        </div>
                    </div>
                    @if (count($movers['down']))
                        <p class="fc-note">{{ __('A slowing customer may be worth a call before they move to another forwarder.') }}</p>
                    @endif
                </section>
            @endif

            @if ($chart)
                <section class="fcard report-chart">
                    <header>
                        <h2>{{ $selected ? $clients[$selected] : __('All customers') }}: {{ __('actual vs. ML forecast') }}</h2>
                    </header>
                    <div class="report-canvas-wrap fc-chart-wrap">
                        <canvas id="fc-chart" role="img" aria-label="{{ __('Monthly shipments, actual and forecast') }}"></canvas>
                    </div>
                    <p class="fc-note">{{ __('Bars are real shipments (cancelled and archived ones left out); the pale bar is this month so far. The orange point is the machine learning model\'s forecast for the whole month.') }}</p>
                </section>
            @endif

            @if ($rows)
                <section class="fcard">
                    <header>
                        <h2>{{ __('Forecast for') }} {{ $nextMonth }}</h2>
                    </header>
                    <div class="report-table-wrap">
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Customer') }}</th>
                                    <th class="num">{{ __('Avg. last 3 months') }}</th>
                                    <th class="num">{{ __('This month so far') }}</th>
                                    <th class="num">{{ __('ML forecast') }}</th>
                                    <th>{{ __('Trend') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $r)
                                    <tr>
                                        <td><a href="{{ route('admin.forecasting', ['client_id' => $r['id']]) }}">{{ $r['name'] }}</a></td>
                                        <td class="num">{{ $fmt($r['recent_avg']) }}</td>
                                        <td class="num">{{ $r['mtd'] }}</td>
                                        <td class="num fc-ml-cell">{{ $fmt($r['next']) }}</td>
                                        <td><span class="fc-trend {{ $r['trend'] }}">{{ ['up' => '▲ '.__('Up'), 'down' => '▼ '.__('Down'), 'steady' => '● '.__('Steady'), 'low' => __('Low volume')][$r['trend']] }}
                                                @if ($r['trend'] !== 'low') {{ $r['change'] > 0 ? '+' : '' }}{{ $r['change'] }}% @endif</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="fc-note">{{ __('Forecasts come from a machine learning model (:model) trained on past monthly shipments: recent months, the same month last year, the season and each customer\'s import / sea mix. It predicts one month ahead. Updated :when.', ['model' => $ml['model'], 'when' => $ml['generated_at'] ? \Carbon\Carbon::parse($ml['generated_at'])->diffForHumans() : '–']) }}</p>
                </section>
            @endif

            @if ($skipped)
                {{-- Collapsed by default: the list can be long. --}}
                <details class="fcard fc-skipped-box">
                    <summary>{{ trans_choice(':count customer has not enough data yet|:count customers have not enough data yet', count($skipped)) }}</summary>
                    <ul class="fc-skipped">
                        @foreach ($skipped as $s)
                            <li>{{ $s['name'] }} <small>{{ __(':n of :min shipments', ['n' => $s['shipments'], 'min' => 6]) }}</small></li>
                        @endforeach
                    </ul>
                    <p class="fc-note">{{ __('A customer is listed once they have 6 shipments over at least 3 months. They still count in the company total.') }}</p>
                </details>
            @endif
        @endif
    </div>
</x-app-layout>

{{--
    FILE PURPOSE
    File   : resources/views/client/dashboard.blade.php
    Feature: Client portal
    Purpose: Client dashboard page.
--}}

<x-app-layout title="{{ __('Welcome to AstraTrack') }}" active="dashboard" legacy-dashboard>
    @push('styles')
        <link href="{{ asset('assets/css/client_dashbroad.css') }}?v=16" rel="stylesheet">
        <link href="{{ asset('assets/css/client_documents.css') }}?v=22" rel="stylesheet">
        <link href="{{ asset('assets/css/client_motion.css') }}?v=1" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/client_dashbroad.js') }}?v=6" defer></script>
        <script src="{{ asset('assets/js/client_motion.js') }}?v=1" defer></script>
    @endpush

    <div class="client-dashboard-page">
        @if ($clientId === 0)
            <p class="notice" role="status">{{ __('Your account is not linked to a client company yet. Please contact AstraTrack staff.') }}</p>
        @endif

        <section class="track">
            <div class="track-text">
                <h2>{{ __('Track your shipment') }}</h2>
                <p>{{ __('Only shipments on your account can be tracked.') }}</p>
            </div>
            <form class="track-form" id="trackForm" data-track-url="{{ route('client.dashboard.track') }}" method="get" novalidate>
                <label class="track-input">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="6.5" />
                        <path d="m20 20-4.2-4.2" />
                    </svg>
                    <input data-suggest="shipment" type="text" id="trackInput" name="q" aria-label="{{ __('Bill of Lading or shipment reference number') }}"
                        aria-describedby="trackError" placeholder="{{ __('Bill of Lading or shipment reference no.') }}" autocomplete="off"
                        maxlength="50">
                </label>
                <button type="submit" class="btn-track">{{ __('Track') }}</button>
            </form>
            <p class="track-error" id="trackError" role="alert" hidden></p>
        </section>

        @if ($documentTasks->isNotEmpty())
            <section class="card cd-dash-card" aria-label="{{ __('Documents needed') }}">
                <div class="card-head">
                    <h2>{{ __('Documents needed') }}</h2><span class="soft-text small">{{ trans_choice(':count item|:count items', $documentTasks->count()) }}
                        {{ trans_choice('across :count shipment|across :count shipments', $documentTasks->pluck('shipment_id')->unique()->count()) }}</span>
                </div>
                <ul class="cd-dash-list">
                    @foreach ($documentTasks->take(6) as $task)
                        <li class="is-{{ $task['tone'] }}"><a
                                href="{{ route('client.shipments.show', $task['shipment_id']) }}#documents"><span
                                    class="cd-dash-doc"><strong>{{ __($task['label']) }}</strong><span>{{ $task['reference'] }}</span></span>
                                @if ($task['tone'] !== 'missing')
                                    <span class="cd-dash-flag">{{ $task['note'] }}</span>
                                @endif
                                <span class="cd-dash-action">{{ __('Upload') }}</span>
                            </a></li>
                    @endforeach
                </ul>
                <p class="soft-text small">{{ __('Starting a new shipment?') }} <a href="{{ route('client.shipment-requests') }}">{{ __('Send us your documents') }}</a>.</p>
            </section>
        @endif

        <section class="stats" aria-label="{{ __('Shipment totals') }}">
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Total Shipments') }}</span></div><strong>{{ number_format($totalShipments) }}</strong>
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('In Progress') }}</span></div>
                <strong>{{ number_format($inProgressShipments) }}</strong><small>{{ __('Documents, customs, or transit') }}</small>
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Delivered') }}</span></div><strong>{{ number_format($deliveredShipments) }}</strong>
            </article>
        </section>

        <section class="row">
            <article class="card" id="shipments">
                <div class="card-head">
                    <h2>{{ __('My Recent Shipments') }}</h2><a href="{{ url('/client/shipments') }}" class="link">{{ __('View all') }}</a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ __('Reference') }}</th>
                                <th>{{ __('Date') }}</th>
                                <th>{{ __('Status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($shipments as $shipment)
                                <tr>
                                    <td data-label="{{ __('Reference') }}" class="strong"><button type="button" class="ref-button"
                                            data-ref="{{ $shipment->reference_no }}"
                                            aria-label="{{ __('View details for :ref', ['ref' => $shipment->reference_no]) }}">{{ $shipment->reference_no }}</button>
                                    </td>
                                    <td data-label="{{ __('Date') }}" class="muted-cell">{{ $shipment->created_at?->translatedFormat('M d, Y') ?? '—' }}</td>
                                    <td data-label="{{ __('Status') }}"><span
                                            class="badge badge-{{ $shipment->dashboard_status_class }}">{{ __($shipment->dashboard_status_label) }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="empty">{{ __('No shipments yet. Shipments linked to your account will appear here.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-foot"><span class="muted">{{ __('Showing :from–:to of :total shipments', ['from' => $shipments->firstItem() ?? 0, 'to' => $shipments->lastItem() ?? 0, 'total' => $shipments->total()]) }}</span>{{ $shipments->onEachSide(2)->links('staff.partials.pager', ['anchor' => 'shipments']) }}</div>
            </article>

            <article class="card">
                <div class="card-head">
                    <h2>{{ __('Recent Updates') }}</h2>
                </div>
                @if ($updates->isEmpty())
                    <p class="empty">{{ __('No updates yet. New shipment activity will show up here.') }}</p>
                @else
                    <ol class="updates">
                        @foreach ($updates as $update)
                            <li class="dot-{{ $update->dashboard_status_class }}">
                                <time>{{ $update->updated_at?->translatedFormat('M d, Y') ?? '—' }}</time><strong>{{ $update->shipment?->reference_no }}
                                    · {{ $update->dashboard_status_label }}</strong>
                                <p>{{ $update->dashboard_note }}</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </article>
        </section>

        <section class="card" id="billing">
            <div class="card-head">
                <h2>{{ __('My Billing & Payments') }}</h2><a href="{{ url('/client/billing') }}" class="link">{{ __('View all') }}</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>{{ __('Billing Reference') }}</th>
                            <th>{{ __('Related Shipment') }}</th>
                            <th class="num">{{ __('Amount Due') }}</th>
                            <th class="num">{{ __('Amount Paid') }}</th>
                            <th>{{ __('Payment Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bills as $bill)
                            @php($paymentStyle = ['paid' => ['Paid', 'green'], 'partial' => ['Partially Paid', 'amber']][$bill->payment_status] ?? ['Unpaid', 'red'])
                            <tr class="bill-row">
                                <td data-label="{{ __('Billing Reference') }}" class="strong"><a class="bill-link"
                                        href="{{ route('billing.index', ['view' => 'detail', 'id' => $bill->billing_id]) }}">{{ $bill->billing_no }}</a></td>
                                <td data-label="{{ __('Related Shipment') }}" class="muted-cell">{{ $bill->reference_no }}</td>
                                <td data-label="{{ __('Amount Due') }}" class="strong num">@money((float) $bill->total_amount)</td>
                                <td data-label="{{ __('Amount Paid') }}" class="muted-cell num">@money((float) $bill->amount_paid)
                                </td>
                                <td data-label="{{ __('Payment Status') }}"><span
                                        class="badge badge-{{ $paymentStyle[1] }}">{{ __($paymentStyle[0]) }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="empty">{{ __('No billing records yet.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-foot"><span class="muted">{{ __('Showing :from–:to of :total records', ['from' => $bills->firstItem() ?? 0, 'to' => $bills->lastItem() ?? 0, 'total' => $billingCount]) }}</span>{{ $bills->onEachSide(2)->links('staff.partials.pager', ['anchor' => 'billing']) }}
            </div>
        </section>
    </div>

    <dialog class="modal" id="detailModal" aria-labelledby="modalTitle">
        <div class="modal-head">
            <div>
                <h2 id="modalTitle" tabindex="-1" autofocus></h2><span class="badge" id="modalStatus"></span>
            </div><button type="button" class="modal-close" id="modalClose" aria-label="{{ __('Close') }}">×</button>
        </div>
        <dl class="detail-grid" id="modalDetails"></dl>
        <h3>{{ __('Progress') }}</h3>
        <ol class="updates" id="modalTimeline"></ol>
    </dialog>
</x-app-layout>

{{--
    FILE PURPOSE
    File   : resources/views/staff/dashboard.blade.php
    Feature: Staff portal
    Purpose: Staff dashboard page.
--}}

<x-app-layout title="{{ __('Dashboard') }}" active="dashboard" :search-action="url('/staff/dashboard#shipments')" search-placeholder="{{ __('Search shipments or clients') }}" legacy-dashboard>
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=15" rel="stylesheet">
    @endpush
    @push('scripts')
        <script>
            window.STAFF_TRACK_URL = @json(route('staff.track'));
        </script>
        <script src="{{ asset('assets/js/staff.js') }}?v=5" defer></script>
    @endpush

    <div class="staff-dashboard">
        <section class="card dashboard-attention">
            <div class="card-head">
                <h2>{{ __('Needs Attention') }}</h2><a class="link" href="{{ url('/staff_shipment.php?arrival=attention') }}">{{ $attentionTotal > 5 ? __('View all :count', ['count' => number_format($attentionTotal)]) : __('View shipments') }}</a>
            </div>
            <div class="attention-list">
                @forelse ($needsAttention as $item)
                    <a class="attention-row"
                        href="{{ route('shipments.show', $item['shipment_id']) }}"><span><strong>{{ $item['reference_no'] }}</strong><small>{{ __($item['current_status']) }}</small></span><span
                            class="attention-date {{ $item['is_overdue'] || ($item['storage']['started'] ?? false) ? 'is-overdue' : '' }}">{{ $item['is_overdue'] ? __('Delivery overdue') : (($item['storage'] ?? null) ? __($item['storage']['started'] ? 'Storage since :date' : 'Free storage ends :date', ['date' => $item['storage']['starts']->translatedFormat('M d')]) : __('ETA :date', ['date' => $item['eta_label'] ?? '—'])) }}</span></a>
                @empty
                    <p class="muted">{{ __('No upcoming arrivals or overdue deliveries.') }}</p>
                @endforelse
            </div>
        </section>

        <section class="stats" aria-label="{{ __('Shipment totals') }}">
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Total Shipments') }}</span></div><strong>{{ number_format($totalShipments) }}</strong>
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Ongoing Shipments') }}</span></div>
                <strong>{{ number_format($ongoingShipments) }}</strong><small>{{ __('Customs, trucking, or delivery') }}</small>
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Completed Shipments') }}</span></div><strong>{{ number_format($completedShipments) }}</strong>
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Outstanding Balances') }}</span></div>@php $outstandingText = \App\Support\Money::text($outstandingAmount); @endphp
                <strong class="stat-amount" style="--chars: {{ strlen($outstandingText) }}">{{ $outstandingText }}</strong><small>{{ __('Unpaid billing records') }}</small>
            </article>
        </section>

        <div class="dash">
            <div class="col">
                <article class="card" id="shipments">
                    <div class="card-head">
                        <h2>{{ __('Recent Shipments') }}</h2><a href="{{ url('/staff_shipment.php') }}" class="link">{{ __('View all') }}</a>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ __('Reference') }}</th>
                                    <th>{{ __('Client') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Updated') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($shipments as $shipment)
                                    <tr>
                                        <td data-label="{{ __('Reference') }}" class="strong"><button type="button" class="ref-button"
                                                data-ref="{{ $shipment->reference_no }}"
                                                aria-label="{{ __('View details for :ref', ['ref' => $shipment->reference_no]) }}">{{ $shipment->reference_no }}</button>
                                        </td>
                                        <td data-label="{{ __('Client') }}" class="muted-cell">{{ $shipment->client?->client_name ?? '—' }}</td>
                                        <td data-label="{{ __('Status') }}"><span
                                                class="badge badge-{{ $shipment->dashboard_status_class }}">{{ __($shipment->dashboard_status_label) }}</span>
                                        </td>
                                        <td data-label="{{ __('Updated') }}" class="muted-cell">
                                            {{ $shipment->status_updates_max_updated_at ? \Illuminate\Support\Carbon::parse($shipment->status_updates_max_updated_at)->translatedFormat('M d') : $shipment->created_at?->translatedFormat('M d') ?? '—' }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="empty">
                                            {{ $search !== '' ? __('No shipments or clients match “:search”.', ['search' => $search]) : __('No shipments recorded yet.') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-foot"><span class="muted">{{ __('Showing :from–:to of :total shipments', ['from' => $shipments->firstItem() ?? 0, 'to' => $shipments->lastItem() ?? 0, 'total' => $shipments->total()]) }}</span>{{ $shipments->onEachSide(1)->links('staff.partials.pager', ['anchor' => 'shipments']) }}</div>
                </article>

                <article class="card" id="billing">
                    <div class="card-head">
                        <h2>{{ __('Billing & Payments') }}</h2><a href="{{ route('billing.index') }}" class="link">{{ __('View all') }}</a>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ __('Bill') }}</th>
                                    <th class="num">{{ __('Due') }}</th>
                                    <th class="num">{{ __('Paid') }}</th>
                                    <th>{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($bills as $bill)
                                    @php(
    [$paymentLabel, $paymentClass] = match ($bill->payment_status) {
        'paid' => ['Paid', 'green'],
        'partial' => ['Partially Paid', 'amber'],
        default => ['Unpaid', 'red']
    }
)
                                    {{-- Only bills on shipments assigned to this staff member can be opened --}}
                                    @php($canOpenBill = (int) $bill->assigned_staff_id === (int) auth()->id())
                                    <tr @class(['bill-row' => $canOpenBill])>
                                        <td data-label="{{ __('Bill') }}" class="strong">@if ($canOpenBill)<a class="bill-link"
                                                href="{{ route('billing.index', ['view' => 'detail', 'id' => $bill->billing_id]) }}">{{ $bill->billing_no }}</a>@else{{ $bill->billing_no }}@endif<small
                                                class="cell-sub">{{ $bill->reference_no }}</small></td>
                                        <td data-label="{{ __('Amount Due') }}" class="strong num">@money((float) $bill->total_amount)
                                        </td>
                                        <td data-label="{{ __('Amount Paid') }}" class="muted-cell num">
                                            @money((float) $bill->amount_paid)</td>
                                        <td data-label="{{ __('Payment Status') }}"><span
                                                class="badge badge-{{ $paymentClass }}">{{ __($paymentLabel) }}</span></td>
                                    </tr>
                                @empty<tr>
                                        <td colspan="4" class="empty">{{ __('No billing records yet.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="card-foot"><span class="muted">{{ __('Showing :from–:to of :total records', ['from' => $bills->firstItem() ?? 0, 'to' => $bills->lastItem() ?? 0, 'total' => $billingCount]) }}</span>{{ $bills->onEachSide(1)->links('staff.partials.pager', ['anchor' => 'billing']) }}</div>
                </article>
            </div>

            <div class="col">
                <article class="card">
                    <h2>{{ __('Shipment Tracking') }}</h2>
                    <p class="muted track-hint">{{ __('Check one of your shipments by its reference number.') }}</p>
                    <form class="track-form" id="trackForm" action="{{ route('staff.track') }}" method="get" novalidate><label
                            class="track-input"><span aria-hidden="true">⌕</span><input data-suggest="shipment" type="text" id="trackInput" name="ref" aria-label="{{ __('Shipment reference number') }}" aria-describedby="trackError"
                                placeholder="{{ __('Enter shipment reference number') }}" autocomplete="off" maxlength="50" value="{{ old('ref') }}"></label><button
                            type="submit" class="btn-track">{{ __('Track') }}</button></form>
                    <p class="track-error" id="trackError" role="alert" @unless (session('track_error')) hidden @endunless>{{ session('track_error') }}</p>
                </article>

                <article class="card compact">
                    <div class="card-head">
                        <h2>{{ __('Recent Transactions') }}</h2><a href="{{ url('/transactions.php') }}" class="link">{{ __('View all') }}</a>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ __('Reference') }}</th>
                                    <th>{{ __('Shipment') }}</th>
                                    <th>{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($transactions as $transaction)
                                    @php(
    [$transactionLabel, $transactionClass] = match ($transaction->status) {
        'completed' => ['Completed', 'green'],
        'ongoing' => ['In Progress', 'blue'],
        'cancelled' => ['Cancelled', 'red'],
        default => ['Pending', 'amber']
    }
)
                                    <tr>
                                        <td data-label="{{ __('Reference') }}" class="strong">
                                            <span>TXN-{{ str_pad((string) $transaction->transaction_id, 4, '0', STR_PAD_LEFT) }}<small>{{ $transaction->created_at?->translatedFormat('M d') ?? '—' }}</small></span>
                                        </td>
                                        <td data-label="{{ __('Shipment') }}" class="muted-cell">{{ $transaction->shipment?->reference_no ?? '—' }}
                                        </td>
                                        <td data-label="{{ __('Status') }}"><span
                                                class="badge badge-{{ $transactionClass }}">{{ __($transactionLabel) }}</span></td>
                                    </tr>
                                @empty<tr>
                                        <td colspan="3" class="empty">{{ __('No transactions yet.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="card">
                    <div class="card-head">
                        <h2>{{ __('Recent Updates') }}</h2>
                    </div>
                    @if ($updates->isEmpty())
                    <p class="empty">{{ __('No updates yet. New shipment activity will show up here.') }}</p>@else<ol class="updates">
                            @foreach ($updates as $update)
                                <li class="dot-{{ $update->dashboard_status_class }}">
                                    <time>{{ $update->updated_at?->translatedFormat('M d, Y') ?? '—' }}</time><strong>{{ $update->shipment?->reference_no ?? '—' }}
                                        · {{ $update->dashboard_status_label }}</strong>
                                    <p>{{ trim((string) $update->remarks) !== '' ? $update->remarks : $update->status }}</p>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </article>
            </div>
        </div>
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

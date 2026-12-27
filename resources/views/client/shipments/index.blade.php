{{--
    FILE PURPOSE
    File   : resources/views/client/shipments/index.blade.php
    Feature: Client portal
    Purpose: Client My Shipments list.
--}}

<x-app-layout title="{{ __('My Shipments') }}" active="shipments" :breadcrumbs="[['Dashboard', route('client.dashboard')], ['My Shipments', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/clint_shipment.css') }}?v=11" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/clint_shipment.js') }}?v=2" defer></script>
    @endpush

    <div class="page client-shipments-page">
        <header class="page-head">
            <div>
                <h1>{{ __('My Shipments') }}</h1>
                <p class="sub">{{ __('Track the status of every shipment on your account.') }}</p>
            </div><a class="btn btn-primary" href="{{ route('client.shipment-requests') }}">{{ __('Request a new shipment') }}</a>
        </header>

        <section class="fcard">
            <nav class="tabs" aria-label="{{ __('Filter by status') }}">
                <a class="tab {{ $statusKey === '' ? 'active' : '' }}"
                    href="{{ route('client.shipments', request()->except('status', 'page')) }}">{{ __('All') }} <span
                        class="tab-count{{ $allCount ? '' : ' is-zero' }}">{{ $allCount }}</span></a>
                @foreach ($groups as $group)
                    <a class="tab {{ $statusKey === $group['key'] ? 'active' : '' }}"
                        href="{{ route('client.shipments', array_merge(request()->except('page', 'status'), ['status' => $group['key']])) }}">{{ __((string) ($group['label'])) }}
                        <span class="tab-count{{ $group['count'] ? '' : ' is-zero' }}">{{ $group['count'] }}</span></a>
                @endforeach
            </nav>

            <form class="toolbar" method="get" action="{{ route('client.shipments') }}" role="search">
                @if ($statusKey !== '')
                    <input type="hidden" name="status" value="{{ $statusKey }}">
                @endif
                <label class="search-field">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="6.5" />
                        <path d="m20 20-4.2-4.2" />
                    </svg>
                    <input data-suggest="shipment" type="search" name="q" value="{{ $search }}"
                        placeholder="{{ __('Search by shipment reference or B/L number') }}" aria-label="{{ __('Search by shipment reference or B/L number') }}">
                </label>
                <select class="select" name="type" data-autosubmit aria-label="{{ __('Filter by type') }}">
                    @foreach ($typeOptions as $value => $label)
                        <option value="{{ $value }}" @selected($typeKey === $value)>{{ __((string) ($label)) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="sr-only">{{ __('Search') }}</button>
            </form>

            <div class="table-wrap">
                <table class="ship-table ship-cards">
                    <thead>
                        <tr>
                            <th>{{ __('Reference') }}</th>
                            <th>{{ __('Type · Mode') }}</th>
                            <th>{{ __('B/L or AWB') }}</th>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Updated') }}</th>
                            <th><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            // where each shipment's delivery stands, and its rating (average of its rated trips)
                            $svc = app(\App\Services\ClientDeliveries::class);
                            $pageIds = collect($shipments->items())->pluck('shipment_id')->map(fn ($id) => (int) $id)->all();
                            $deliveryState = $svc->latestDeliveryStatus($pageIds);
                            $shipRatings = $svc->shipmentRatings($pageIds);
                            $deliveryTab = ['scheduled' => 'scheduled', 'in_transit' => 'on_the_way', 'arrived' => 'on_the_way', 'delivered' => 'to_confirm', 'failed' => 'problems', 'cancelled' => 'problems'];
                            $deliveryLabel = ['scheduled' => __('Delivery scheduled'), 'in_transit' => __('On the way'), 'arrived' => __('Truck arrived'), 'delivered' => __('Delivered'), 'failed' => __('Delivery failed'), 'cancelled' => __('Delivery cancelled')];
                        @endphp
                        @forelse ($shipments as $shipment)
                            <tr>
                                <td data-label="{{ __('Reference') }}"><a class="row-link"
                                        href="{{ route('client.shipments.show', $shipment->shipment_id) }}">{{ $shipment->reference_no }}</a>
                                </td>
                                <td data-label="{{ __('Type · Mode') }}">{{ ucfirst((string) $shipment->transaction_type) }} ·
                                    {{ ucfirst((string) $shipment->mode) }}</td>
                                <td data-label="{{ __('B/L or AWB') }}">{{ $shipment->bl_awb_no ?: '—' }}</td>
                                <td data-label="{{ __('Date') }}">{{ $shipment->created_at?->translatedFormat('M d, Y') ?? '—' }}</td>
                                <td data-label="{{ __('Status') }}"><span
                                        class="badge badge-{{ $shipment->stage? match (mb_strtolower((string) $shipment->stage->stage_group)) {'pending documents', 'on hold' => 'amber','in transit' => 'teal','delivered' => 'green','cancelled' => 'red',default => 'blue'}: 'blue' }}">{{ __((string) ($shipment->dashboard_status_label)) }}</span>
                                    @php($dState = $deliveryState[(int) $shipment->shipment_id] ?? null)
                                    @if ($dState)
                                        <a class="ship-delivery-link" href="{{ route('client.deliveries', ['tab' => $dState === 'delivered' && ($shipRatings[(int) $shipment->shipment_id] ?? null) ? 'completed' : ($deliveryTab[$dState] ?? 'on_the_way')]) }}">{{ $deliveryLabel[$dState] ?? ucfirst($dState) }}</a>
                                    @endif
                                    @if ($r = $shipRatings[(int) $shipment->shipment_id] ?? null)
                                        <span class="ship-rating" aria-label="{{ __('Rated :avg out of 5', ['avg' => $r['avg']]) }}"><span aria-hidden="true">★</span> {{ $r['avg'] }}</span>
                                    @endif
                                </td>
                                <td data-label="{{ __('Updated') }}">
                                    {{ $shipment->status_updates_max_updated_at ? \Illuminate\Support\Carbon::parse($shipment->status_updates_max_updated_at)->translatedFormat('M d, Y') : $shipment->created_at?->translatedFormat('M d, Y') ?? '—' }}
                                </td>
                                <td data-label="{{ __('Action') }}"><a class="btn btn-secondary"
                                        href="{{ route('client.shipments.show', $shipment->shipment_id) }}">{{ __('View Details') }}</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="empty">
                                    {{ $search !== '' || $statusKey !== '' || $typeKey !== '' ? __('No shipments match these filters.') : __('No shipments have been linked to your account yet.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-foot">
                <span class="soft-text">{{ __('Showing') }} {{ $shipments->firstItem() ?? 0 }}–{{ $shipments->lastItem() ?? 0 }} {{ __('of') }}
                    {{ $shipments->total() }} {{ __('shipments') }}</span>
                {{ $shipments->onEachSide(1)->links('staff.partials.pager', ['anchor' => null]) }}
            </div>
        </section>
    </div>
</x-app-layout>

{{--
    FILE PURPOSE
    File   : resources/views/staff/shipments/index.blade.php
    Feature: Staff portal
    Purpose: Staff shipment list page.
--}}

<x-app-layout title="Shipment Management" active="shipments">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/staff_shipment.css') }}?v=10" rel="stylesheet">
        <link href="{{ asset('assets/css/shipment_list.css') }}?v=3" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/staff_shipment.js') }}?v=2" defer></script>
    @endpush

    <div class="page">
        <header class="page-head">
            <div>
                <h1>Shipment Management</h1>
            </div><a class="btn btn-primary" href="{{ route('shipments.add') }}"><svg class="list-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg> Add Shipment</a>
        </header>

        <section class="fcard">
            <nav class="tabs" aria-label="Filter by status">
                <a class="tab {{ $statusKey === '' ? 'active' : '' }}"
                    href="{{ request()->fullUrlWithQuery(['status' => null, 'page' => null]) }}">All <span class="tab-count{{ ($tabCounts[''] ?? 0) ? '' : ' is-zero' }}">{{ number_format($tabCounts[''] ?? 0) }}</span></a>
                @foreach ($groups as $key => $group)
                    <a class="tab {{ $key === $statusKey ? 'active' : '' }}"
                        href="{{ request()->fullUrlWithQuery(['status' => $key, 'page' => null]) }}">{{ $group['label'] }} <span class="tab-count{{ ($tabCounts[$key] ?? 0) ? '' : ' is-zero' }}">{{ number_format($tabCounts[$key] ?? 0) }}</span></a>
                @endforeach
            </nav>

            <form class="toolbar" method="get" action="{{ route('staff.shipments') }}" role="search">
                @if ($statusKey !== '')
                    <input type="hidden" name="status" value="{{ $statusKey }}">
                @endif
                <label class="search-field"><svg class="list-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg><input data-suggest="shipment,client" type="text" name="q"
                        value="{{ $search }}" placeholder="Search by shipment reference or client"
                        aria-label="Search by shipment reference or client"></label>
                <select class="select" name="date" data-autosubmit aria-label="Filter by date">
                    @foreach ($dateOptions as $value => $label)
                        <option value="{{ $value }}" @selected($value === $dateKey)>{{ $label }}</option>
                    @endforeach
                </select>
                <select class="select" name="arrival" data-autosubmit aria-label="Filter by shipment key dates">
                    @foreach ($arrivalOptions as $value => $label)
                        <option value="{{ $value }}" @selected($value === $arrivalKey)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($search !== '' || $statusKey !== '' || $dateKey !== '' || $arrivalKey !== '')
                    <a class="list-clear" href="{{ route('staff.shipments') }}">Clear filters</a>
                @endif
                @if ($perPage !== 10)
                    <input type="hidden" name="per" value="{{ $perPage }}">
                @endif
                <button type="submit" class="sr-only">Search</button>
            </form>

            <div class="table-wrap">
                <table class="ship-table ship-list">
                    <thead>
                        <tr>
                            <th scope="col">Shipment</th>
                            <th scope="col">Client</th>
                            <th scope="col">Dates</th>
                            <th scope="col">Type</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shipments as $shipment)
                            @php($status = $shipment->dashboard_status)
                            @php($lastUpdated = $shipment->status_updates_max_updated_at ? \Illuminate\Support\Carbon::parse($shipment->status_updates_max_updated_at) : $shipment->created_at)
                            <tr>
                                <td class="ref" data-label="Shipment"><div class="cell"><a
                                        href="{{ route('shipments.show', $shipment->shipment_id) }}">{{ $shipment->reference_no }}</a><small><span class="list-sr">B/L or AWB No. </span>{{ $shipment->bl_awb_no ?: 'No B/L or AWB yet' }}</small></div>
                                </td>
                                <td data-label="Client"><div class="cell">{{ $shipment->client?->client_name ?? '—' }}</div></td>
                                <td data-label="Dates"><div class="cell">{{ $shipment->eta_date ? 'ETA ' . $shipment->eta_date->format('M d, Y') : 'No ETA yet' }}<small>Created {{ $shipment->created_at?->format('M d, Y') ?? '—' }}</small>
                                        @if ($shipment->first_free_day)
                                            <small>Free day {{ $shipment->first_free_day->format('M d, Y') }}</small>
                                        @endif
                                        @if ($shipment->dashboard_overdue)
                                            <small class="list-overdue">Delivery overdue</small>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Type"><div class="cell">{{ ucfirst((string) $shipment->transaction_type) }}<small>{{ ucfirst((string) $shipment->mode) }}</small></div></td>
                                <td data-label="Status"><div class="cell"><span class="badge badge-{{ $status['class'] }}">{{ $status['label'] }}</span><small>Updated {{ $lastUpdated?->format('M d, Y') ?? '—' }}</small></div></td>
                                <td data-label="Actions">
                                    <div class="row-actions">
                                        @if ($shipment->dashboard_edit_allowed)
                                            <a class="btn-sm btn-sm-edit"
                                            href="{{ route('shipments.edit', $shipment->shipment_id) }}">Edit</a>@else<a class="btn-sm btn-sm-view"
                                                href="{{ route('shipments.show', $shipment->shipment_id) }}">View</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @empty
                                <tr>
                                    <td class="empty" colspan="6">
                                        {{ $search !== '' || $statusKey !== '' || $dateKey !== '' || $arrivalKey !== '' ? 'No shipments match your filters.' : 'No shipments yet.' }}
                                        @if ($search !== '' || $statusKey !== '' || $dateKey !== '' || $arrivalKey !== '')
                                            <a class="link" href="{{ route('staff.shipments') }}">Clear filters</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="ship-foot">
                    <p>Showing {{ $shipments->firstItem() ?? 0 }}–{{ $shipments->lastItem() ?? 0 }} of {{ $total }}
                        shipment{{ $total === 1 ? '' : 's' }}</p>
                    <form class="per-page" method="get" action="{{ url()->current() }}">
                        @foreach (request()->except(['per', 'page', 'export']) as $key => $value)
                            @if (is_scalar($value) && (string) $value !== '')
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <label for="perPage">Rows</label>
                        <select id="perPage" name="per" data-autosubmit>
                            @foreach ([10, 25, 50] as $size)
                                <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit">Show</button></noscript>
                    </form>
                    {{ $shipments->onEachSide(1)->links('staff.partials.pager', ['anchor' => 'shipment-list']) }}
                </div>
            </section>
        </div>
    </x-app-layout>

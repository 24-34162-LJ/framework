{{--
    FILE PURPOSE
    File   : resources/views/admin/shipments/index.blade.php
    Feature: Shipments
    Purpose: Admin shipment management list page.
--}}

<x-app-layout title="Shipment Management" active="shipments">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=12" rel="stylesheet">
        <link href="{{ asset('assets/css/shipment_list.css') }}?v=4" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/shipments.js') }}?v=4" defer></script>
    @endpush

    <div class="page">
        @if (session('success'))
            <p class="flash flash-success" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="flash flash-error" role="alert">{{ session('error') }}</p>
        @endif
        <header class="page-head">
            <div>
                <h1>Shipment Management</h1>
            </div>
            <div class="head-buttons"><a class="btn btn-secondary" data-export href="{{ request()->fullUrlWithQuery(['export' => 1]) }}"><svg class="list-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14" /></svg> Export</a><a
                    class="btn btn-primary" href="{{ route('shipments.add') }}"><svg class="list-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg> Add Shipment</a></div>
        </header>

        <section class="fcard">
            <nav class="tabs tabs-compact" aria-label="Filter by status">
                @php($onUnassigned = $staffKey === 'unassigned' && $statusKey === '' && $scope !== 'archived')
                @php($keepStaff = $staffKey === 'unassigned' ? null : ($staffKey ?: null))
                <a class="tab {{ $statusKey === '' && $scope !== 'archived' && !$onUnassigned ? 'active' : '' }}"
                    href="{{ request()->fullUrlWithQuery(['status' => null, 'scope' => null, 'staff' => $keepStaff, 'page' => null, 'export' => null]) }}">All
                    <span class="tab-count{{ ($tabCounts[''] ?? 0) ? '' : ' is-zero' }}">{{ number_format($tabCounts[''] ?? 0) }}</span></a>
                @foreach ($groups as $key => $group)
                    <a class="tab {{ $key === $statusKey && $scope !== 'archived' ? 'active' : '' }}"
                        href="{{ request()->fullUrlWithQuery(['status' => $key, 'scope' => null, 'staff' => $keepStaff, 'page' => null, 'export' => null]) }}">{{ $group['label'] }}
                        <span class="tab-count{{ ($tabCounts[$key] ?? 0) ? '' : ' is-zero' }}">{{ number_format($tabCounts[$key] ?? 0) }}</span></a>
                @endforeach
                <a class="tab {{ $onUnassigned ? 'active' : '' }}"
                    href="{{ request()->fullUrlWithQuery(['staff' => 'unassigned', 'status' => null, 'scope' => null, 'page' => null, 'export' => null]) }}">Unassigned
                    <span class="tab-count{{ $unassignedCount ? '' : ' is-zero' }}">{{ number_format($unassignedCount) }}</span></a>
                <a class="tab {{ $scope === 'archived' ? 'active' : '' }}"
                    href="{{ request()->fullUrlWithQuery(['scope' => 'archived', 'status' => null, 'staff' => $keepStaff, 'page' => null, 'export' => null]) }}">Archived
                    <span class="tab-count{{ ($archivedCount) ? '' : ' is-zero' }}">{{ number_format($archivedCount) }}</span></a>
            </nav>

            <form class="toolbar" method="get" action="{{ route('admin.shipments') }}" role="search">
                @if ($statusKey !== '')
                    <input type="hidden" name="status" value="{{ $statusKey }}">
                @endif
                <input type="hidden" name="scope" value="{{ $scope }}">
                <label class="search-field"><svg class="list-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg><input data-suggest="shipment,client" type="text" name="q"
                        value="{{ $search }}" placeholder="Search by reference, client, B/L or container no."
                        aria-label="Search by reference, client, B/L or container no."></label>
                <select class="select" name="staff" data-autosubmit aria-label="Filter by staff">
                    <option value="">All Staff</option>
                    <option value="unassigned" @selected($staffKey === 'unassigned')>Unassigned</option>
                    @foreach ($staffList as $staff)
                        <option value="{{ $staff->user_id }}" @selected((string) $staff->user_id === $staffKey)>{{ $staff->full_name }}</option>
                    @endforeach
                </select>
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
                @if ($filtering)
                    <a class="list-clear" href="{{ route('admin.shipments') }}">Clear filters</a>
                @endif
                @if ($perPage !== 10)
                    <input type="hidden" name="per" value="{{ $perPage }}">
                @endif
                <button type="submit" class="sr-only">Search</button>
            </form>

            <div class="bulk-assign-bar" id="bulkAssignBar" hidden><strong><span id="bulkSelectedCount">0</span> selected</strong><button
                    type="button" class="btn-sm" id="bulkAssignOpen">♙ Assign to…</button><button type="button" class="bulk-clear"
                    id="bulkClear">Clear selection</button><span>Unassigned shipments only</span></div>

            <div class="table-wrap">
                <table class="ship-table ship-list">
                    <thead>
                        <tr>
                            <th class="select-col"><input type="checkbox" id="selectVisible"
                                    aria-label="Select all unassigned shipments on this page"></th>
                            <th scope="col">Shipment</th>
                            <th scope="col">Client</th>
                            <th scope="col">Dates</th>
                            <th scope="col">Type</th>
                            <th scope="col">Status</th>
                            <th scope="col">Staff</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shipments as $shipment)
                            @php($status = $shipment->dashboard_status)
                            @php($lastUpdated = $shipment->status_updates_max_updated_at ? \Illuminate\Support\Carbon::parse($shipment->status_updates_max_updated_at) : $shipment->created_at)
                            <tr data-shipment-row="{{ $shipment->shipment_id }}" data-reference="{{ $shipment->reference_no }}">
                                <td class="select-col" data-label="Select">
                                    @if (!$shipment->assigned_staff_id && $shipment->isOpen())
                                        <input type="checkbox" class="shipment-select" value="{{ $shipment->shipment_id }}"
                                            aria-label="Select {{ $shipment->reference_no }} for assignment">
                                    @endif
                                </td>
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
                                        @if ($scope === 'archived')
                                            <small class="row-archived">Archived {{ $shipment->archived_at?->format('M d, Y') ?? '—' }}</small>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Type"><div class="cell">{{ ucfirst((string) $shipment->transaction_type) }}<small>{{ ucfirst((string) $shipment->mode) }}</small></div></td>
                                <td data-label="Status"><div class="cell"><span class="badge badge-{{ $status['class'] }}">{{ $status['label'] }}</span><small>Updated {{ $lastUpdated?->format('M d, Y') ?? '—' }}</small></div></td>
                                <td data-label="Staff">
                                    @if ($shipment->assignedStaff)
                                        <span class="staff-chip"><span
                                                class="chip-av">{{ collect(preg_split('/\s+/', trim($shipment->assignedStaff->full_name)))->filter()->take(2)->map(fn($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}</span>{{ $shipment->assignedStaff->full_name }}</span>
                                    @elseif (!$shipment->isOpen())
                                    <span class="soft-text">Unassigned</span>@else<button type="button" class="assign-row"
                                            data-assign-one="{{ $shipment->shipment_id }}"
                                            data-reference="{{ $shipment->reference_no }}">● Unassigned <span>Assign</span></button>
                                    @endif
                                </td>
                                <td data-label="Actions">
                                    <div class="row-actions">
                                        @if (!$shipment->archived_at)
                                            <a class="btn-sm btn-sm-edit"
                                            href="{{ route('shipments.edit', $shipment->shipment_id) }}">Edit</a>@else<a class="btn-sm btn-sm-view"
                                                href="{{ route('shipments.show', $shipment->shipment_id) }}">View</a>
                                        @endif
                                        <div class="more">
                                            <button type="button" class="btn-sm btn-sm-more" data-more aria-haspopup="true"
                                                aria-expanded="false"
                                                aria-label="More actions for {{ $shipment->reference_no }}">⋮</button>
                                            <div class="more-menu" role="menu" hidden><a role="menuitem"
                                                    href="{{ route('shipments.show', $shipment->shipment_id) }}">View details</a><button
                                                    role="menuitem" type="button" data-copy="{{ $shipment->reference_no }}">Copy
                                                    reference</button>
                                                @unless ($shipment->archived_at)
                                                    <button role="menuitem"
                                                        type="button" class="menu-danger" data-delete-shipment
                                                        data-url="{{ route('shipments.destroy', $shipment->shipment_id) }}"
                                                        data-reference="{{ $shipment->reference_no }}">Archive shipment</button>
                                                @endunless
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            @empty
                                <tr>
                                    <td class="empty" colspan="8">
                                        {{ $filtering ? 'No shipments match your search.' : 'No shipments yet.' }} @if ($filtering)
                                            <a class="link" href="{{ route('admin.shipments') }}">Clear filters</a>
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
                    {{ $shipments->onEachSide(1)->links('staff.partials.pager', ['anchor' => 'shipments']) }}
                </div>
            </section>
        </div>

        <dialog class="assignment-dialog" id="assignmentDialog" aria-labelledby="assignmentTitle"
            data-endpoint="{{ route('admin.shipments.assign') }}" data-csrf="{{ csrf_token() }}">
            <header class="assignment-head">
                <div>
                    <h2 id="assignmentTitle">Assign staff</h2>
                    <p id="assignmentSubtitle">Active staff only</p>
                </div><button type="button" data-assignment-close aria-label="Close">×</button>
            </header>
            <label class="assignment-search"><span class="sr-only">Search active staff</span><input id="assignmentSearch" type="search"
                    placeholder="Search staff"></label>
            <div class="assignment-staff-list" id="assignmentStaffList">
                {{-- Least busy staff first --}}
                @foreach ($staffList->sortBy(fn ($staff) => (int) ($staffLoad[$staff->user_id] ?? 0)) as $staff)
                    <label class="assignment-staff" data-staff-card data-staff-name="{{ mb_strtolower($staff->full_name) }}"><input
                            type="radio" name="assignment_staff" value="{{ $staff->user_id }}"><span
                            class="assignment-avatar">{{ collect(preg_split('/\s+/', trim($staff->full_name)))->filter()->take(2)->map(fn($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') }}</span><span
                            class="assignment-staff-info"><strong>{{ $staff->full_name }}</strong><small>{{ (int) ($staffLoad[$staff->user_id] ?? 0) }}
                                open shipments</small></span><span class="assignment-selected">Selected</span></label>
                @endforeach
            </div>
            <div class="assignment-no-staff" id="assignmentNoStaff" @if ($staffList->isNotEmpty()) hidden @endif><strong>No active
                    staff</strong>
                <p>Activate a staff account in User Management to make an assignment.</p>
            </div>
            <p class="assignment-preview" id="assignmentPreview" hidden></p>
            <footer class="assignment-foot"><button type="button" class="btn btn-secondary" data-assignment-close>Cancel</button><button
                    type="button" class="btn btn-primary" id="assignmentSubmit" disabled>Assign</button></footer>
        </dialog>
        <div class="assignment-toast" id="assignmentToast" role="status" hidden></div>

        <dialog class="assignment-dialog delete-dialog" id="deleteShipmentDialog" aria-labelledby="deleteShipmentTitle">
            <form method="POST" id="deleteShipmentForm">
                @csrf
                @method('DELETE')
                <header class="assignment-head">
                    <div>
                        <h2 id="deleteShipmentTitle">Archive shipment?</h2>
                        <p id="deleteShipmentSubtitle"></p>
                    </div><button type="button" data-delete-close aria-label="Close">×</button>
                </header>
                <div class="delete-body">
                    <p>The shipment is moved to the Archive and hidden from lists and reports. Nothing is deleted: its documents, billing,
                        customs details and timeline are kept, and you can restore it from Archive.</p>
                    <label>Reason (optional)<input type="text" name="reason" maxlength="200" autocomplete="off"></label>
                    <label>Type <strong id="deleteShipmentReference"></strong> to confirm<input type="text" name="confirm_reference"
                            id="deleteShipmentConfirm" autocomplete="off" spellcheck="false"></label>
                </div>
                <footer class="assignment-foot"><button type="button" class="btn btn-secondary" data-delete-close>Cancel</button><button
                        type="submit" class="btn btn-danger" id="deleteShipmentSubmit" disabled>Move to archive</button></footer>
            </form>
        </dialog>
    </x-app-layout>

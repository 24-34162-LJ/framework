{{--
    FILE PURPOSE
    File   : resources/views/shipments/show.blade.php
    Feature: Shipments
    Purpose: Shipment details page for staff / admin.
--}}

<x-app-layout :title="$shipment->reference_no . ' · ' . __('Shipment Details')" active="shipments">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=14" rel="stylesheet">
        <link href="{{ asset('assets/css/shipment_details.css') }}?v=38" rel="stylesheet">
        <link href="{{ asset('assets/css/shipment_status.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/customs_processing.css') }}?v=9" rel="stylesheet">
        <link href="{{ asset('assets/css/client_documents.css') }}?v=22" rel="stylesheet">
        {{-- staff.css resets every margin to 0, which removes the browser's modal centring; restore it. --}}
        <style>
            .lifecycle-dialog[open],
            .document-dialog[open],
            .dlg[open],
            .customs-dialog[open] {
                margin: auto;
            }
        </style>
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/shipments.js') }}?v=5" defer></script>
        <script src="{{ asset('assets/js/shipment_status.js') }}?v=10" defer></script>
        <script src="{{ asset('assets/js/customs_processing.js') }}?v=3" defer></script>
        <script src="{{ asset('assets/js/shipment_details.js') }}?v=16" defer></script>
        <script src="{{ asset('assets/js/auto_refresh.js') }}?v=2" data-version-url="{{ route('shipments.version', $shipment->shipment_id, false) }}" defer></script>
        <script src="{{ asset('assets/js/shipment_audit.js') }}?v=4" defer></script>
        <script src="{{ asset('assets/js/shipment_documents_manager.js') }}?v=4" defer></script>
        <script src="{{ asset('assets/js/shipment_lifecycle.js') }}?v=3" defer></script>
        <script src="{{ asset('assets/js/client_documents.js') }}?v=5" defer></script>
    @endpush
    @php
        $latestCustoms = $shipment->customsProcessingRecords->first();
        $role = auth()->user()->role;
        $isOnHold = $shipment->current_status === 'On Hold';
        $ymd = fn($date): string => $date ? \Illuminate\Support\Carbon::parse($date)->format('Y-m-d') : '';
        $customsJson = fn($record): string => json_encode(
            [
                'customs_id' => $record->customs_id,
                'entry_no' => $record->entry_no,
                'declaration_type' => $record->declaration_type,
                'lodgement_date' => $ymd($record->lodgement_date),
                'assessment_status' => $record->assessment_status,
                'customs_value' => $record->customs_value,
                'duties_taxes_amount' => $record->duties_taxes_amount,
                'duties_paid_date' => $ymd($record->duties_paid_date),
                'clearance_date' => $ymd($record->clearance_date),
                'examination_lane' => $record->examination_lane,
                'customs_remarks' => $record->customs_remarks,
            ],
            JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG,
        );
        $deliveryJson = $delivery
            ? json_encode(
                [
                    'delivery_id' => $delivery->delivery_id,
                    'trucker' => $delivery->trucker,
                    'driver_name' => $delivery->driver_name,
                    'driver_user_id' => $delivery->driver_user_id,
                    'plate_no' => $delivery->plate_no,
                    'scheduled_date' => $ymd($delivery->scheduled_date),
                    'scheduled_time' => (string) $delivery->scheduled_time,
                    'delivery_address' => $delivery->delivery_address,
                    'receiving_contact' => $delivery->receiving_contact,
                    'delivered_date' => $ymd($delivery->delivered_date),
                    'status' => $delivery->status,
                    'scheduled_time_end' => (string) $delivery->scheduled_time_end,
                    'driver_notes' => $delivery->driver_notes,
                    'container_ids' => array_map('intval', $delivery->container_ids ?? []),
                    'client_address_id' => $delivery->client_address_id,
                ],
                JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG,
            )
            : '';
        $customsFormOpen = $errors->any() && old('_form') === 'customs';
        $deliveryFormOpen = $errors->any() && old('_form') === 'delivery';
        $customsValues = $customsFormOpen ? old() : [];
        $deliveryValues = $deliveryFormOpen ? old() : [];
        $knownDeclarationTypes = ['Import · Consumption', 'Import · Warehousing', 'Export', 'Other'];
        $truckStatus = [
            'scheduled' => ['Scheduled', 'amber'],
            'in_transit' => ['In Transit', 'teal'],
            'delivered' => ['Delivered', 'green'],
            'cancelled' => ['Cancelled', 'red'],
        ];
        $initials = fn(?string $name): string => collect(preg_split('/\s+/', trim((string) $name)))
            ->filter()
            ->take(2)
            ->map(fn($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    @endphp

    <div class="page shipment-details-page">
        <header class="page-head">
            <div>
                <h1 class="shipment-title">{{ $shipment->reference_no }} <span class="status-badge-slot" data-status-badge><span
                            class="badge badge-{{ $statusClass }}">{{ __((string) ($statusLabel)) }}</span></span></h1>
                <p class="shipment-sub">{{ $shipment->client?->client_name ?? __('No client') }} · {{ ucfirst($shipment->transaction_type) }} ·
                    {{ ucfirst($shipment->mode) }}{{ filled($shipment->bl_awb_no) ? ' · ' . $modeLabels['document'] . ' ' . $shipment->bl_awb_no : '' }}</p>
            </div>
            <div class="head-buttons">
                <a class="btn btn-secondary" href="{{ \App\Support\ShipmentListUrl::for(auth()->user()) }}">{{ __('← Back to Shipments') }}</a>
                <a class="btn btn-secondary" href="{{ url('/shipment-management/shipment_summary.php?id=' . $shipment->shipment_id) }}">{{ __('Print Summary') }}</a>
                @if (!$isArchived && (!$isShipmentClosed || $role === 'admin'))
                    <a class="btn btn-secondary" href="{{ route('shipments.edit', $shipment->shipment_id) }}">{{ __('Edit Shipment') }}</a>
                @endif
                <div class="more head-more">
                    <button type="button" class="btn btn-secondary btn-more" data-more aria-haspopup="true" aria-expanded="false"
                        aria-label="{{ __('More actions') }}">&#8943;</button>
                    <div class="more-menu" role="menu" hidden>
                        <button role="menuitem" type="button" data-copy="{{ $shipment->reference_no }}">{{ __('Copy reference') }}</button>
                        @if ($role === 'admin' && ($isArchived || $isShipmentClosed || $isOnHold))
                            <button role="menuitem" type="button" data-lifecycle-action="reopen">{{ __('Reopen shipment') }}</button>
                        @endif
                        @if (!$isArchived && !$isShipmentClosed && !$isOnHold)
                            <button role="menuitem" type="button" data-lifecycle-action="hold">{{ __('Put on hold') }}</button>
                        @endif
                        @if ($role === 'admin' && !$isArchived && !$isShipmentClosed)
                            <button role="menuitem" type="button" data-lifecycle-action="cancel">{{ __('Cancel shipment') }}</button>
                        @endif
                        @if ($role === 'admin' && !$isArchived && $isShipmentClosed)
                            <button role="menuitem" type="button" data-lifecycle-action="archive">{{ __('Archive shipment') }}</button>
                        @endif
                    </div>
                </div>
                @if (!$isArchived)
                    <button class="btn btn-primary" type="button" data-status-open aria-haspopup="dialog">{{ __('Update Status') }}</button>
                @endif
            </div>
        </header>

        @if (session('success'))
            <p class="flash" role="status">{{ session('success') }}</p>
        @endif
        @if ($unbilledDuties && !$isArchived)
            <div class="flash flash-action" role="status">
                <span>{{ __('Duties and taxes of') }} <strong>@money($unbilledDuties['amount'])</strong> {{ __('from Customs Details aren\'t billed yet.') }}</span>
                <a class="btn btn-primary" href="{{ $unbilledDuties['url'] }}">{{ __('Create duties bill') }}</a>
            </div>
        @endif
        @if (session('error'))
            <p class="flash flash-error" role="alert">{{ session('error') }}</p>
        @endif
        @if ($errors->any() && !in_array(old('_form'), ['customs', 'delivery'], true))
            <p class="flash flash-error" role="alert">{{ $errors->first() }}</p>
        @endif
        @if ($isArchived)
            <div class="shipment-archived-banner"><strong>{{ __('Archived shipment') }}</strong><span>{{ __('This record is hidden from active shipment lists. Its shipment and billing history is retained.') }}</span>
                @if ($role === 'admin')
                    <button type="button" data-lifecycle-action="reopen">{{ __('Restore and reopen') }}</button>
                @endif
            </div>
        @endif

        <section class="fcard stepper-card" aria-label="{{ __('Shipment stages') }}">
            <ol class="stepper" id="stepperList">
                @foreach (array_filter($progress['items'], fn(array $item): bool => $item['kind'] === 'stage') as $item)
                    <li class="step step-{{ $item['state'] }}"><span class="step-dot">
                            @if ($item['state'] === 'done')
                                ✓
                            @endif
                        </span><span class="step-text"><span class="step-label">{{ __((string) ($item['label'])) }}</span><span
                                class="step-date">{{ $item['short'] }}</span></span></li>
                @endforeach
            </ol>
        </section>

        @php
            $issues = collect($consistencyChecks)->where('ok', false)->values();
        @endphp
        {{-- Only records that disagree are listed; the card is hidden when everything matches --}}
        @if ($issues->isNotEmpty())
            <section class="fcard consistency-card has-issues" id="consistency" aria-labelledby="consistencyTitle">
                <header class="consistency-head">
                    <h2 class="consistency-title" id="consistencyTitle">{{ __('Records to fix') }}</h2>
                    <span class="consistency-sum">{{ $issues->count() }} {{ $issues->count() === 1 ? 'issue' : 'issues' }}</span>
                </header>
                <ul class="consistency-list">
                    @foreach ($issues as $check)
                        <li class="is-issue">
                            <span class="consistency-mark" aria-hidden="true">!</span>
                            <div>
                                <strong>{{ __((string) $check['issue']) }}</strong>
                                <p>{{ $check['detail'] }}@if (!empty($check['missing']) && !$isArchived)
                                        <button type="button" class="link" data-request-missing="{{ json_encode(array_values($check['missing'])) }}">{{ __('Request missing files') }}</button>
                                        <a href="{{ $check['link'] }}">{{ __('Upload instead') }}</a>
                                    @elseif ($check['link'])
                                        <a href="{{ $check['link'] }}">{{ __('Fix it') }}</a>
                                    @endif</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <div class="shipment-tabs" id="shipmentTabs" role="tablist" aria-label="{{ __('Shipment sections') }}" data-shipment-id="{{ $shipment->shipment_id }}" hidden></div>
        <div class="cols">
            <div class="col-left">
                <section data-tab="{{ __('Overview') }}" id="overview" class="fcard collapse-card is-expanded">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Shipment Information') }}</h2>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="shipmentInfoMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="shipmentInfoMore">
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Client Name') }}</div>
                                <div class="val">{{ $shipment->client?->client_name ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Shipment Date') }}</div>
                                <div class="val">{{ $shipment->created_at?->translatedFormat('M d, Y') ?? '—' }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Assigned Staff') }}</div>
                                <div class="val">
                                    @if ($role === 'admin')
                                        <span class="assigned">
                                            @if ($shipment->assignedStaff)
                                                <span class="staff-chip"><span
                                                    class="chip-av">{{ $initials($shipment->assignedStaff->full_name) }}</span>{{ $shipment->assignedStaff->full_name }}</span>@else<span
                                                    class="soft-text">{{ __('Unassigned') }}</span>
                                                @endif @if ($canReassign)
                                                    <button type="button" class="link"
                                                        data-open-dialog="reassignDialog">{{ __('Reassign') }}</button>
                                                @endif
                                        </span>
                                        @else{{ $shipment->assignedStaff?->full_name ?? __('Unassigned') }}
                                    @endif
                                </div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Last Updated') }}</div>
                                <div class="val"><span
                                        data-last-updated>{{ $progress['lastUpdated']?->translatedFormat('M d, Y · g:i A') ?? '—' }}</span></div>
                            </div>
                        </div>
                        <div class="dfield">
                            <div class="lbl">{{ __('Description / Remarks') }}</div>
                            <p class="remarks">{{ filled($shipment->remarks) ? $shipment->remarks : '—' }}</p>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Overview') }}" class="fcard collapse-card is-expanded" id="key-dates">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Key Dates') }}</h2>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="keyDatesMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="keyDatesMore">
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Estimated Arrival (ETA)') }}</div>
                                <div class="val">{{ $shipment->eta_date?->translatedFormat('M d, Y') ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('First Free Day') }}</div>
                                <div class="val">{{ $shipment->first_free_day?->translatedFormat('M d, Y') ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Delivery Due Date') }}</div>
                                <div class="val">{{ $shipment->delivery_due_date?->translatedFormat('M d, Y') ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Actual Arrival') }}</div>
                                <div class="val"><span
                                        data-actual-arrival>{{ $shipment->actual_arrival_date?->translatedFormat('M d, Y') ?? '—' }}</span></div>
                            </div>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Cargo & Invoice') }}" id="cargo" class="fcard collapse-card is-expanded">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Cargo and Route') }}</h2>
                            <p>{{ ucfirst($shipment->transaction_type) }} · {{ ucfirst($shipment->mode) }} ·
                                {{ $shipment->port_of_loading ?: '—' }} → {{ $shipment->port_of_discharge ?: '—' }}</p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="cargoMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="cargoMore">
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Transaction Type · Mode') }}</div>
                                <div class="val">{{ ucfirst($shipment->transaction_type) }} · {{ ucfirst($shipment->mode) }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ $modeLabels['document'] }}</div>
                                <div class="val">{{ $shipment->bl_awb_no ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ $modeLabels['movement'] }}</div>
                                <div class="val">{{ $shipment->vessel_or_flight ?: '—' }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Shipper') }}</div>
                                <div class="val">{{ $shipment->shipper_name ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Consignee') }}</div>
                                <div class="val">{{ $shipment->consignee_name ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('HS Code') }}</div>
                                <div class="val">{{ $shipment->hs_code ?: '—' }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ $modeLabels['origin'] }}</div>
                                <div class="val">{{ $shipment->port_of_loading ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ $modeLabels['destination'] }}</div>
                                <div class="val">{{ $shipment->port_of_discharge ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Packages · Gross Weight · CBM') }}</div>
                                <div class="val">{{ $shipment->total_packages !== null ? number_format((int) $shipment->total_packages) : '—' }} ·
                                    {{ $shipment->total_gross_weight !== null ? rtrim(rtrim(number_format((float) $shipment->total_gross_weight, 3), '0'), '.') : '—' }}
                                    {{ __('kg') }} · {{ $shipment->measurement_cbm !== null ? rtrim(rtrim(number_format((float) $shipment->measurement_cbm, 3), '0'), '.') : '—' }} {{ __('CBM') }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Incoterm') }}</div>
                                <div class="val">{{ $shipment->incoterm ?: '—' }}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Cargo & Invoice') }}" id="invoice" class="fcard collapse-card is-expanded">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Invoice and Values') }}</h2>
                            <p>{{ $shipment->invoice_no ?: '—' }} · {{ $shipment->currency ?: '—' }}
                                {{ $shipment->invoice_value !== null ? number_format((float) $shipment->invoice_value, 2) : '—' }}</p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="invoiceMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="invoiceMore">
                        <div class="field-row field-row-3">
                            <div class="dfield">
                                <div class="lbl">{{ __('Invoice No.') }}</div>
                                <div class="val">{{ $shipment->invoice_no ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Currency') }}</div>
                                <div class="val">{{ $shipment->currency ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Invoice Value') }}</div>
                                <div class="val">{{ $shipment->invoice_value !== null ? number_format((float) $shipment->invoice_value, 2) : '—' }}</div>
                            </div>
                        </div>
                        <div class="field-row field-row-3">
                            <div class="dfield">
                                <div class="lbl">{{ __('Freight Amount') }}</div>
                                <div class="val">{{ $shipment->freight_amount !== null ? number_format((float) $shipment->freight_amount, 2) : '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('FOB Value') }}</div>
                                <div class="val">{{ $shipment->fob_value !== null ? number_format((float) $shipment->fob_value, 2) : '—' }}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Cargo & Invoice') }}" id="containers" class="fcard collapse-card is-expanded">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Containers') }}</h2>
                            <p>{{ $shipment->containers->count() }}
                                {{ $shipment->containers->count() === 1 ? 'container' : 'containers' }}@if ($shipment->containers->isNotEmpty())
                                    · {{ $shipment->containers->first()->size_type ?: '—' }} ·
                                    {{ $shipment->containers->first()->container_no }}
                                @endif
                            </p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="containersMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="containersMore">
                        @if ($shipment->containers->isNotEmpty())
                            <div class="table-wrap">
                                <table class="ship-table">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Container No.') }}</th>
                                            <th>{{ __('Seal No.') }}</th>
                                            <th>{{ __('Size / Type') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody id="containerRows" data-more="10">
                                        @foreach ($shipment->containers as $container)
                                            <tr>
                                                <td>{{ $container->container_no }}</td>
                                                <td>{{ $container->seal_no ?: '—' }}</td>
                                                <td>{{ $container->size_type ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                        </div>@else<div class="empty-containers"><span aria-hidden="true">□</span><span>{{ __('No containers for this') }}
                                    {{ $shipment->mode }} {{ __('shipment.') }}</span></div>
                        @endif
                    </div>
                </section>

                <section data-tab="{{ __('Customs') }}" class="fcard collapse-card is-expanded" id="customs">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Customs Processing') }}</h2>
                            <p>
                                @if ($shipment->customsProcessingRecords->isNotEmpty())
                                    {{ $shipment->customsProcessingRecords->first()->entry_no ?: __('Entry not recorded') }} ·
                                    Assessment: {{ ucfirst($shipment->customsProcessingRecords->first()->assessment_status) }} ·
                                    {{ $shipment->customsProcessingRecords->first()->examination_lane ? ucfirst($shipment->customsProcessingRecords->first()->examination_lane) . ' lane' : __('Lane not assigned') }}
                                @else
                                    Not yet filed
                                @endif
                            </p>
                        </div>
                        <div class="collapse-actions"><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                                aria-controls="customsMore">{{ __('Show less') }}</button>
                            @if ($canChangeDetails)
                                @if ($latestCustoms)
                                    <button class="link" type="button" data-customs-edit
                                    data-customs="{{ $customsJson($latestCustoms) }}">{{ __('Edit') }}</button><button class="link" type="button"
                                        data-customs-add>{{ __('Add entry') }}</button>@else<button class="link"
                                        type="button" data-customs-add>{{ __('Add details') }}</button>
                                @endif
                            @endif
                        </div>
                    </div>
                    <div class="collapse-body" id="customsMore">
                        @forelse ($shipment->customsProcessingRecords as $customs)
                            <div class="shipment-record">
                                <div class="customs-record-head"><span class="soft-text small">@if ($shipment->customsProcessingRecords->count() > 1)<strong
                                            class="customs-entry-label">{{ $loop->first ? __('Current entry') : __('Earlier entry') }}</strong> · @endif {{ __('Updated') }}
                                        {{ $customs->updated_at?->translatedFormat('M d, Y · g:i A') ?? '—' }}{{ $customs->updatedBy?->full_name ? ' · ' . $customs->updatedBy->full_name : '' }}</span>
                                    @if ($canChangeDetails && !$loop->first)
                                        <button class="link" type="button" data-customs-edit
                                            data-customs="{{ $customsJson($customs) }}">{{ __('Edit') }}</button>
                                    @endif
                                </div>
                                <div class="field-row">
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Entry No.') }}</div>
                                        <div class="val">{{ $customs->entry_no ?: '—' }}</div>
                                    </div>
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Declaration Type') }}</div>
                                        <div class="val">{{ $customs->declaration_type ?: '—' }}</div>
                                    </div>
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Lodgement Date') }}</div>
                                        <div class="val">{{ $customs->lodgement_date?->translatedFormat('M d, Y') ?? '—' }}</div>
                                    </div>
                                </div>
                                <div class="field-row">
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Assessment Status') }}</div>
                                        <div class="val">{{ ucfirst($customs->assessment_status) }}</div>
                                    </div>
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Examination Lane') }}</div>
                                        <div class="val">{{ $customs->examination_lane ? ucfirst($customs->examination_lane) : '—' }}
                                        </div>
                                    </div>
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Clearance Date') }}</div>
                                        <div class="val">{{ $customs->clearance_date?->translatedFormat('M d, Y') ?? '—' }}</div>
                                    </div>
                                </div>
                                <div class="field-row">
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Customs Value') }}</div>
                                        <div class="val">
                                            {{ $customs->customs_value !== null ? \App\Support\Money::text($customs->customs_value) : '—' }}
                                        </div>
                                    </div>
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Duties and Taxes') }}</div>
                                        <div class="val">
                                            {{ $customs->duties_taxes_amount !== null ? \App\Support\Money::text($customs->duties_taxes_amount) : '—' }}
                                        </div>
                                    </div>
                                    <div class="dfield">
                                        <div class="lbl">{{ __('Duties Paid Date') }}</div>
                                        <div class="val">{{ $customs->duties_paid_date?->translatedFormat('M d, Y') ?? '—' }}</div>
                                    </div>
                                </div>
                                @if (filled($customs->customs_remarks))
                                    <p class="soft-text">{{ $customs->customs_remarks }}</p>
                                @endif
                            </div>
                        @empty<div class="customs-empty"><span class="customs-empty-icon" aria-hidden="true">＋</span>
                                <div><strong>{{ __('Not yet filed') }}</strong></div>
                            </div>
                        @endforelse
                    </div>
                </section>

                <section data-tab="{{ __('Documents') }}" class="fcard collapse-card shipment-documents-card is-expanded" id="documents">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Documents') }}</h2>
                            <p>{{ $documents->count() }} {{ $documents->count() === 1 ? 'document' : 'documents' }}
                                @if ($pendingReviewCount)
                                    <span class="cd-pill cd-pill-pending">{{ $pendingReviewCount }} {{ __('to review') }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="collapse-actions"><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                                aria-controls="documentsMore">{{ __('Show less') }}</button>
                            @if (!$isArchived)
                                <button type="button" class="link" data-request-doc="B/L or AWB">{{ __('Request from client') }}</button>
                            @endif
                            <button type="button" class="link" data-documents-open>{{ __('Upload document') }}</button>
                        </div>
                    </div>
                    <div class="collapse-body" id="documentsMore">
                        @if ($errors->has('doc_type') || $errors->has('review_note') || $errors->has('due_date') || $errors->has('file'))
                            <p class="flash flash-error" role="alert">
                                {{ $errors->first('doc_type') ?: ($errors->first('review_note') ?: ($errors->first('due_date') ?: $errors->first('file'))) }}
                            </p>
                        @endif
                        @if ($documentRequests->isNotEmpty())
                            <div class="document-checklist" aria-label="{{ __('Documents requested from the client') }}">
                                @foreach ($documentRequests as $openRequest)
                                    <div class="document-check-row is-missing">
                                        <span class="document-check-icon" aria-hidden="true">•</span>
                                        <span>{{ $openRequest->doc_type }} <small
                                                class="cd-pill cd-pill-request {{ $openRequest->isOverdue() ? 'is-overdue' : '' }}">{{ __('Requested') }}{{ $openRequest->due_date ? ' · due ' . $openRequest->due_date->translatedFormat('M d') : '' }}{{ $openRequest->isOverdue() ? ' · overdue' : '' }}</small></span>
                                        <strong>{{ __('Waiting for client') }}</strong>
                                        @if (!$isArchived)
                                            <form method="post"
                                                action="{{ route('documents.request.cancel', $openRequest->request_id) }}"
                                                class="cd-inline-form">@csrf<button type="submit" class="link cd-link-muted">{{ __('Cancel request') }}</button></form>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        {{-- Every file makes its own place here, named after its document type. Nothing is listed until it has a file. --}}
                        <div class="doc-slots">
                            @foreach (app(\App\Services\ShipmentDocumentService::class)->groups($documents) as $groupName => $groupDocuments)
                                <section class="doc-slot" aria-label="{{ $groupName }}" data-more="10">
                                    <h3>{{ $groupName }}@if ($groupDocuments->count() > 1)
                                            <small>{{ $groupDocuments->count() }} {{ __('files') }}</small>
                                        @endif
                                    </h3>
                                    @foreach ($groupDocuments as $document)
                                        @php
                                            $status = $document->review_status ?? 'accepted';
                                        @endphp
                                        <div class="doc-file {{ $status === 'pending' ? 'cd-row-pending' : '' }}">
                                            <div class="doc-file-info">
                                                <strong>{{ $document->original_name ?: basename((string) $document->file_path) }}</strong>
                                                <small>{{ $document->available ? ($document->file_size >= 1048576 ? number_format($document->file_size / 1048576, 1) . ' MB' : number_format(max(1, $document->file_size / 1024), 0) . ' KB') : __('File unavailable') }}
                                                    · {{ $document->uploadedBy?->full_name ?? '—' }}
                                                    · {{ $document->uploaded_at?->translatedFormat('M d, Y') ?? '—' }}</small>
                                                @if (filled($document->remarks))
                                                    <small>{{ $document->remarks }}</small>
                                                @endif
                                                @if (($document->source ?? 'staff') === 'client')
                                                    <small class="cd-pill cd-pill-client">{{ __('Client') }}</small>
                                                @endif
                                                @if ($document->replaces_document_id)
                                                    <small>{{ __('Replaces an earlier version') }}</small>
                                                @endif
                                            </div>
                                            <div class="doc-file-status">
                                                    <span
                                                        class="cd-status cd-status-{{ $status }}">{{ ['pending' => 'Pending review', 'accepted' => 'Accepted', 'rejected' => 'Rejected'][$status] ?? ucfirst($status) }}</span>
                                                    @if ($status === 'rejected' && $document->review_note)
                                                        <small class="cd-muted">“{{ $document->review_note }}”</small>
                                                    @endif
                                                    @if ($document->reviewedBy && $status !== 'pending')
                                                        <small class="cd-muted">{{ __('by') }} {{ $document->reviewedBy->full_name }}</small>
                                                    @endif
                                                    @include('partials.document-ai-check', [
                                                        'document' => $document,
                                                        'audience' => 'staff',
                                                    ])
                                            </div>
                                                    <div class="document-actions">
                                                        @if ($document->available)
                                                            <a class="btn-sm btn-sm-view"
                                                                href="{{ route('shipments.documents.download', ['documentId' => $document->document_id, 'view' => 1]) }}"
                                                                target="_blank" rel="noopener">{{ __('View') }}</a><a class="btn-sm"
                                                            href="{{ route('shipments.documents.download', $document->document_id) }}">{{ __('Download') }}</a>@else<span
                                                                class="soft-text small">{{ __('Unavailable') }}</span>
                                                        @endif
                                                        @if ($status === 'pending')
                                                            <form method="post"
                                                                action="{{ route('documents.review', $document->document_id) }}"
                                                                class="cd-inline-form">@csrf<input type="hidden" name="decision"
                                                                    value="accept"><button type="submit"
                                                                    class="btn-sm cd-accept">{{ __('Accept') }}</button></form>
                                                            <details class="cd-reject">
                                                                <summary class="btn-sm cd-reject-btn">{{ __('Reject') }}</summary>
                                                                <form method="post"
                                                                    action="{{ route('documents.review', $document->document_id) }}">
                                                                    @csrf<input type="hidden" name="decision"
                                                                        value="reject"><label>{{ __('Reason for the client') }}<input
                                                                            name="review_note" maxlength="255" required
                                                                            placeholder="{{ __('e.g. Page 2 is missing') }}"></label><button
                                                                        type="submit" class="btn btn-primary">{{ __('Reject and notify') }}</button>
                                                                </form>
                                                            </details>
                                                        @endif
                                                        @if ($role === 'admin')
                                                            <button type="button" class="document-delete"
                                                                data-document-delete="{{ $document->document_id }}"
                                                                data-file-name="{{ basename((string) $document->file_path) }}">{{ __('Delete') }}</button>
                                                        @endif
                                                    </div>
                                        </div>
                                    @endforeach
                                </section>
                            @endforeach
                            @if (!$isArchived)
                                <button type="button" class="doc-slot-add" data-documents-open>{{ __('+ Add new file') }}</button>
                            @endif
                        </div>
                        @if ($documentHistory->isNotEmpty())
                            <details class="cd-history">
                                <summary>{{ __('Version history') }} · {{ $documentHistory->count() }} {{ __('replaced') }}
                                    {{ $documentHistory->count() === 1 ? 'file' : 'files' }}</summary>
                                <ul>
                                    @foreach ($documentHistory as $old)
                                        <li><strong>{{ $old->doc_type }}</strong>
                                            <span>{{ $old->original_name ?: basename((string) $old->file_path) }}</span> <small
                                                class="cd-muted">{{ __('uploaded') }} {{ $old->uploaded_at?->translatedFormat('M d, Y') }} · {{ __('replaced') }}
                                                {{ $old->superseded_at?->translatedFormat('M d, Y') }}</small>
                                            @if ($old->available)
                                                <a class="btn-sm"
                                                    href="{{ route('shipments.documents.download', $old->document_id) }}">{{ __('Download') }}</a>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                        <div class="document-footer"><span>{{ $documents->where('available', true)->count() }}
                                {{ $documents->where('available', true)->count() === 1 ? 'file' : 'files' }} {{ __('available') }}</span>
                            @if ($documents->where('available', true)->isNotEmpty())
                                <a href="{{ route('shipments.documents.download-all', $shipment->shipment_id) }}">{{ __('Download accepted documents') }}</a>
                            @endif
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Delivery') }}" class="fcard collapse-card is-expanded" id="delivery">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Delivery Information') }}</h2>
                            <p>{{ $delivery ? ($delivery->trucker ?: __('Trucking details')) . ' · ' . ucfirst(str_replace('_', ' ', $delivery->status)) : __('Not yet scheduled') }}
                            </p>
                        </div>
                        <div class="collapse-actions"><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                                aria-controls="deliveryMore">{{ __('Show less') }}</button>
                            @if ($canChangeDetails)
                                @if ($delivery)
                                    <button class="link" type="button" data-delivery-edit
                                    data-delivery="{{ $deliveryJson }}">{{ __('Edit') }}</button>@else<button class="link" type="button"
                                        data-delivery-add>{{ __('Schedule delivery') }}</button>
                                @endif
                            @endif
                        </div>
                    </div>
                    <div class="collapse-body" id="deliveryMore">
                        @if ($delivery)
                            <div class="field-row">
                                <div class="dfield">
                                    <div class="lbl">{{ __('Trucking Company') }}</div>
                                    <div class="val">{{ $delivery->trucker ?: '—' }}</div>
                                </div>
                                <div class="dfield">
                                    <div class="lbl">{{ __('Pickup Schedule') }}</div>
                                    <div class="val">
                                        {{ $delivery->scheduled_date?->translatedFormat('M d, Y') ?? '—' }}{{ $delivery->scheduled_time ? ' · ' . substr((string) $delivery->scheduled_time, 0, 5) : '' }}
                                    </div>
                                </div>
                                <div class="dfield">
                                    <div class="lbl">{{ __('Delivery Status') }}</div>
                                    <div class="val">
                                        @if (isset($truckStatus[$delivery->status]))
                                            <span
                                                class="badge badge-{{ $truckStatus[$delivery->status][1] }}">{{ __((string) ($truckStatus[$delivery->status][0])) }}</span>
                                        @else
                                            —
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Delivery Address') }}</div>
                                <div class="val">{{ $delivery->delivery_address ?: '—' }}</div>
                            </div>
                            <div class="field-row">
                                <div class="dfield">
                                    <div class="lbl">{{ __('Driver Name') }}</div>
                                    <div class="val">{{ $delivery->driver?->full_name ?? ($delivery->driver_name ?: '—') }}@if ($delivery->driver_user_id) <span class="badge badge-teal">{{ __('Driver app') }}</span>@endif
                                        @if ($delivery->driver?->phone)<div class="sub"><a href="tel:{{ $delivery->driver->phone }}">{{ $delivery->driver->phone }}</a></div>@endif</div>
                                </div>
                                <div class="dfield">
                                    <div class="lbl">{{ __('Plate No.') }}</div>
                                    <div class="val">{{ $delivery->plate_no ?: '—' }}</div>
                                </div>
                                <div class="dfield">
                                    <div class="lbl">{{ __('Receiving Contact') }}</div>
                                    <div class="val">{{ $delivery->receiving_contact ?: '—' }}</div>
                                </div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Delivered Date') }}</div>
                                <div class="val">{{ $delivery->delivered_date?->translatedFormat('M d, Y') ?? __('To be confirmed') }}</div>
                        </div>
                            @include('shipments._delivery_map', ['delivery' => $delivery])
                            @include('shipments._delivery_proof', ['delivery' => $delivery])
                            @include('shipments._delivery_confirmation', ['delivery' => $delivery])
                        @else<div class="customs-empty"><span class="customs-empty-icon" aria-hidden="true">↗</span>
                                <div><strong>{{ __('Delivery not scheduled') }}</strong></div>
                                @if ($canChangeDetails)
                                    <button class="btn btn-primary" type="button" data-delivery-add>{{ __('Schedule delivery') }}</button>
                                @endif
                            </div>
                        @endif
                    </div>
                </section>
            </div>

            <aside class="col-right">
                <section class="fcard progress" data-tab="{{ __('History') }}" id="progress">
                    <div class="card-head">
                        <h2 class="card-title">{{ __('Shipment Progress') }}</h2>
                    </div>
                    <ol class="timeline" id="timelineList">
                        @foreach ($progress['items'] as $item)
                            <li class="tl-item tl-{{ $item['state'] }}">
                                <div class="tl-indicator"><span class="tl-dot">
                                        @if ($item['state'] === 'done')
                                            ✓
                                        @endif
                                    </span><span class="tl-line"></span></div>
                                <div class="tl-text">
                                    <div class="tl-label"><span>{{ __((string) ($item['label'])) }}</span>
                                        @if ($item['state'] === 'current' || $item['kind'] === 'exception')
                                            <span
                                                class="badge badge-{{ $item['kind'] === 'exception' ? $item['colour'] : 'blue' }}">{{ __('Current') }}</span>
                                        @endif
                                    </div>
                                    <div class="tl-date">{{ $item['date'] }}</div>
                                    @if ($item['note'] !== '')
                                        <p class="tl-note">{{ $item['note'] }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
                <section class="fcard audit" data-tab="{{ __('History') }}" id="audit">
                    <div class="card-head">
                        <h2 class="card-title">{{ __('Audit Trail') }}</h2><button class="link audit-open" type="button" data-audit-open
                            aria-haspopup="dialog">{{ __('View all') }}</button>
                    </div>
                    <div id="auditBody">
                        @if ($latestAudit->isNotEmpty())
                            <ul class="audit-list">
                                @foreach ($latestAudit as $activity)
                                    <li><time
                                            datetime="{{ $activity->created_at?->toAtomString() }}">{{ $activity->created_at?->translatedFormat('M d · g:i A') ?? '—' }}</time><span>{{ $activity->performed_by_name ? $activity->performed_by_name . ': ' : '' }}{{ $activity->description }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @else<p class="soft-text">{{ __('No activity recorded for this shipment yet.') }}</p>
                        @endif
                    </div>
                </section>
            </aside>
        </div>
    </div>

    <dialog class="sdlg" id="statusDialog" aria-labelledby="statusDlgTitle"
        data-endpoint="{{ route('shipments.status.update', $shipment->shipment_id) }}"
        data-state="{{ json_encode($statusModalState, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}">
        <div class="sdlg-head">
            <div>
                <h2 id="statusDlgTitle">{{ __('Update Shipment Status') }}</h2>
                <p class="sdlg-sub">{{ __('Shipment') }} <strong id="sfRef"></strong> <span id="sfCurrentBadge"></span></p>
            </div><button type="button" class="sdlg-x" data-status-close aria-label="{{ __('Close') }}">&times;</button>
        </div>
        <form class="sdlg-form" id="statusForm" novalidate autocomplete="off">
            <input type="hidden" name="shipment_id" value="{{ $shipment->shipment_id }}">
            <div class="sdlg-body">
                <div class="sf-banner" id="sfBanner" role="alert" hidden></div>
                @if (auth()->user()->role === 'admin')
                    <label class="sf-correct" id="sfCorrectWrap"><span class="sf-switch"><input type="checkbox" id="sfCorrect"
                                name="correction_toggle" role="switch"><span></span></span><span><strong>{{ __('Correct a previous stage') }}</strong><small>{{ __('Admin only. Allows moving backwards and makes remarks mandatory.') }}</small></span></label>
                @endif
                <div class="sf-field" data-field="stage"><label class="sf-label" for="sfStage"><span id="sfStageLabel">{{ __('New Stage') }} <span
                                class="req">*</span></span></label><select class="select" id="sfStage" name="stage"></select>
                    <div class="sf-help" id="sfCurrent"></div>
                    <div class="sf-note" id="sfNote" hidden></div>
                    <div class="sf-note sf-warn" id="sfWarn" hidden>{{ __('Correcting a stage updates the timeline and is recorded in the Audit Trail.') }}</div>
                </div>
                <div class="sf-field" data-field="occurred_at"><label class="sf-label" for="sfAt">{{ __('Date and Time') }} <span
                            class="req">*</span><span class="hint">{{ __('Defaults to now') }}</span></label><input type="datetime-local"
                        id="sfAt" name="occurred_at" step="60"></div>
                <div class="sf-field" data-field="actual_arrival_date"><label class="sf-label" for="sfArrival">{{ __('Actual Arrival') }} <span
                            class="hint" id="sfArrivalHint">{{ __('Optional') }}</span></label><input type="date" id="sfArrival" name="actual_arrival_date">
                    <div class="sf-help" id="sfArrivalHelp">{{ __('Record the shipment\'s arrival date. Leave blank if it has not arrived.') }}</div>
                </div>
                <div class="sf-field" data-field="reason" id="sfReasonField" hidden><label class="sf-label" for="sfReason">{{ __('Reason') }} <span
                            class="req">*</span></label><select class="select" id="sfReason" name="reason">
                        <option value="">{{ __('Select a reason') }}</option>
                        <option>{{ __('Missing documents') }}</option>
                        <option>{{ __('Client request') }}</option>
                        <option>{{ __('Payment issue') }}</option>
                        <option>{{ __('Customs issue') }}</option>
                        <option>{{ __('Other') }}</option>
                    </select></div>
                <div class="sf-field" data-field="remarks"><label class="sf-label" for="sfRemarks">{{ __('Remarks') }} <span class="req"
                            id="sfRemarksReq" hidden>*</span><span class="hint" id="sfRemarksHint">{{ __('Optional') }}</span></label>
                    <textarea id="sfRemarks" name="remarks" maxlength="255" rows="3" placeholder="{{ __('Add a note for the shipment timeline...') }}"></textarea>
                    <div class="sf-meta"><span class="sf-help">{{ __('Visible in the timeline and Audit Trail.') }}</span><span class="sf-counter"
                            id="sfCounter">0 / 255</span></div>
                </div>
                <label class="sf-notify"><input type="checkbox" id="sfNotify" name="notify" value="1"
                        checked><span><strong>{{ __('Notify client in AstraTrack') }}</strong><small>{{ __('Adds an in-app notification and shows the update in the client\'s shipment timeline.') }}</small></span></label>
            </div>
            <div class="sdlg-foot"><button type="button" class="btn btn-secondary" id="sfCancel"
                    data-status-close>{{ __('Cancel') }}</button><button type="submit" class="btn btn-primary" id="sfSave">{{ __('Save Update') }}</button>
            </div>
        </form>
        <div class="sdlg-form" id="statusConfirm" hidden>
            <div class="sdlg-body">
                <div class="sf-confirm"><span class="sf-confirm-ico" aria-hidden="true">✓</span>
                    <h3 id="sfConfirmText">{{ __('Mark this shipment as Delivered?') }}</h3>
                    <p>{{ __('This marks the shipment as completed.') }}</p>
                    <div class="sf-flow" id="sfConfirmFlow"></div>
                    <p class="sf-small" id="sfConfirmSmall"></p>
                </div>
            </div>
            <div class="sdlg-foot"><button type="button" class="btn btn-secondary" id="sfConfirmBack">{{ __('Back') }}</button><button
                    type="button" class="btn btn-primary" id="sfConfirmYes">{{ __('Yes, mark as Delivered') }}</button></div>
        </div>
    </dialog>

    @if ($role === 'admin')
        <dialog class="dlg" id="reassignDialog" aria-labelledby="reassignDlgTitle">
            <form method="post" action="{{ route('shipments.reassign', $shipment->shipment_id) }}" autocomplete="off"
                id="reassignForm" data-current-staff="{{ (int) $shipment->assigned_staff_id }}">
                @csrf
                <input type="hidden" name="action" value="reassign">
                <input type="hidden" name="staff_id" id="reassignStaffId" value="">
                <section id="reassignPickerPanel">
                    <header class="assign-detail-head">
                        <div>
                            <h2 id="reassignDlgTitle">{{ __('Reassign staff') }}</h2>
                            <p>{{ __('Active staff only') }}</p>
                        </div><button type="button" data-close-dialog aria-label="{{ __('Close') }}">&times;</button>
                    </header>
                    <label class="assign-detail-search"><span class="sr-only">{{ __('Search staff') }}</span><input type="search"
                            id="reassignSearch" placeholder="{{ __('Search staff') }}"></label>
                    <div class="assign-detail-list">
                        @foreach ($staffList as $staff)
                            <label class="assign-detail-option" data-reassign-staff data-name="{{ mb_strtolower($staff->full_name) }}">
                                <input type="radio" name="staff_choice" value="{{ $staff->user_id }}"
                                    data-name-label="{{ $staff->full_name }}" data-open-count="{{ (int) $staff->open_shipments }}">
                                <span class="assignment-avatar">{{ $initials($staff->full_name) }}</span>
                                <span class="assignment-staff-info"><strong>{{ $staff->full_name }}</strong>
                                    @if ((int) $staff->user_id === (int) $shipment->assigned_staff_id)
                                    <small>{{ __('Current assignment') }}</small>@else<small>{{ (int) $staff->open_shipments }} {{ __('open shipments') }}</small>
                                    @endif
                                </span>
                                <span class="assignment-selected">{{ __('Selected') }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($staffList->isEmpty())
                        <div class="assignment-no-staff"><strong>{{ __('No active staff') }}</strong>
                            <p>{{ __('Activate a staff account in User Management to make an assignment.') }}</p>
                        </div>
                    @endif
                    <footer class="assignment-foot"><button type="button" class="btn btn-secondary"
                            data-close-dialog>{{ __('Cancel') }}</button><button type="button" class="btn btn-primary" id="reassignContinue"
                            disabled>{{ __('Continue') }}</button></footer>
                </section>
                <section id="reassignConfirmPanel" hidden>
                    <div class="reassign-confirm-head">
                        <h2>{{ __('Reassign staff?') }}</h2>
                        <p>{{ $shipment->reference_no }} · {{ $shipment->client?->client_name }}</p>
                    </div>
                    <div class="reassign-compare">
                        <div><small>{{ __('Current staff') }}</small><strong
                                id="reassignCurrentName">{{ $shipment->assignedStaff?->full_name ?? __('Unassigned') }}</strong></div><span
                            aria-hidden="true">→</span>
                        <div><small>{{ __('New staff') }}</small><strong id="reassignNewName">—</strong></div>
                    </div>
                    <p class="reassign-confirm-copy">This shipment will be reassigned. Its current shipment status will stay the same; only
                        the staff assignment will change.</p>
                    <div class="dlg-actions"><button type="button" class="btn btn-secondary" id="reassignBack">{{ __('Back') }}</button><button
                            type="submit" class="btn btn-primary" id="reassignSave">{{ __('Reassign') }}</button></div>
                </section>
            </form>
        </dialog>
    @endif

    <dialog class="document-dialog" id="documentsDialog" aria-labelledby="documentsDialogTitle"
        data-upload-endpoint="{{ url('/shipment-management/shipment_documents_upload.php') }}"
        data-extract-endpoint="{{ url('/shipment-management/shipment_add.php') }}?ajax=extract"
        data-shipment-id="{{ $shipment->shipment_id }}">
        <form id="documentsUploadForm" enctype="multipart/form-data">
            <header class="document-dialog-head">
                <div>
                    <h2 id="documentsDialogTitle">{{ __('Upload shipment documents') }}</h2>
                    <p>{{ $shipment->reference_no }} · {{ __('Add one or more files. A combined PDF is separated by document type.') }}</p>
                </div><button type="button" data-documents-close aria-label="{{ __('Close') }}">&times;</button>
            </header>
            <div class="document-dialog-body">
                <label class="document-dropzone" id="documentDropzone"><input type="file" id="documentFiles"
                        accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx" multiple><strong>{{ __('Choose files or drag them here') }}</strong><span>{{ __('PDF, JPG, PNG, XLS, XLSX · Up to 10 MB per file') }}</span></label>
                <div class="document-queue" id="documentQueue" aria-live="polite">
                    <p class="document-queue-empty">{{ __('No files selected.') }}</p>
                </div>
                <p class="document-upload-message" id="documentUploadMessage" role="status" hidden></p>
            </div>
            <footer class="document-dialog-foot"><span id="documentUploadProgress">{{ __('Uploads are recorded in the shipment audit trail.') }}</span>
                <div><button type="button" class="btn btn-secondary" data-documents-close>{{ __('Cancel') }}</button><button type="submit"
                        class="btn btn-primary" id="documentUploadSubmit" disabled>{{ __('Upload documents') }}</button></div>
            </footer>
        </form>
    </dialog>

    <dialog class="lifecycle-dialog" id="shipmentActionDialog" aria-labelledby="shipmentActionTitle"
        data-endpoint="{{ url('/shipment-management/shipment_lifecycle.php') }}" data-shipment-id="{{ $shipment->shipment_id }}">
        <form id="shipmentActionForm">
            <input type="hidden" name="action" id="shipmentActionValue"><input type="hidden" name="shipment_id"
                value="{{ $shipment->shipment_id }}">
            <header>
                <div>
                    <h2 id="shipmentActionTitle">{{ __('Shipment action') }}</h2>
                    <p>{{ $shipment->reference_no }} · {{ $shipment->client?->client_name }}</p>
                </div><button type="button" data-lifecycle-close aria-label="{{ __('Close') }}">&times;</button>
            </header>
            <div class="lifecycle-body">
                <p id="shipmentActionPrompt"></p>
                <label id="lifecycleReasonField" hidden>{{ __('Reason') }} <span class="required-mark">*</span><select name="reason"
                        id="lifecycleReason">
                        <option value="">{{ __('Select a reason') }}</option>
                        <option>{{ __('Missing documents') }}</option>
                        <option>{{ __('Client request') }}</option>
                        <option>{{ __('Payment issue') }}</option>
                        <option>{{ __('Customs issue') }}</option>
                        <option>{{ __('Operational issue') }}</option>
                        <option>{{ __('Other') }}</option>
                    </select></label>
                <label id="lifecycleRemarksField">{{ __('Remarks') }} <span class="optional-mark">{{ __('(optional)') }}</span>
                    <textarea name="remarks" id="lifecycleRemarks" maxlength="255" rows="3" placeholder="{{ __('Add a note for the shipment record') }}"></textarea>
                </label>
                <p class="lifecycle-error" id="lifecycleError" role="alert" hidden></p>
            </div>
            <footer><button type="button" class="btn btn-secondary" data-lifecycle-close>{{ __('Cancel') }}</button><button type="submit"
                    class="btn btn-primary" id="lifecycleSubmit">{{ __('Continue') }}</button></footer>
        </form>
    </dialog>

    @php
        $cv = fn(string $key, $fallback = '') => $customsValues[$key] ?? $fallback;
        $postedType = (string) $cv('declaration_type');
        $customDeclarationPosted =
            $postedType === '__other__' || ($postedType !== '' && !in_array($postedType, $knownDeclarationTypes, true));
        $customTypeValue =
            (string) ($cv('declaration_type_custom') ?: ($customDeclarationPosted && $postedType !== '__other__' ? $postedType : ''));
    @endphp
    <dialog class="customs-dialog" id="customsDialog" aria-labelledby="customsDialogTitle"
        data-auto-open="{{ $customsFormOpen ? '1' : '0' }}">
        <form method="post" action="{{ route('shipments.customs.save', $shipment->shipment_id) }}#customs" id="customsForm"
            novalidate>
            @csrf
            <input type="hidden" name="_form" value="customs">
            <input type="hidden" name="customs_id" id="customsId" value="{{ $cv('customs_id') }}">
            <header class="customs-dialog-head">
                <div>
                    <h2 id="customsDialogTitle">{{ __('Add Customs Details') }}</h2>
                    <p>{{ $shipment->reference_no }} · {{ $shipment->client?->client_name }}</p>
                </div>
                <button type="button" class="customs-dialog-close" data-customs-close aria-label="{{ __('Close') }}">&times;</button>
            </header>
            <div class="customs-dialog-body">
                @if ($customsFormOpen)
                    <div class="customs-error-banner" role="alert">{{ $errors->first() }}</div>
                @endif
                <div class="customs-form-grid">
                    <label>{{ __('Entry No.') }}<input name="entry_no" type="text" maxlength="50" value="{{ $cv('entry_no') }}"
                            placeholder="e.g. C-2026-0148">
                        @if ($customsFormOpen && $errors->has('entry_no'))
                            <small class="customs-field-error">{{ $errors->first('entry_no') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Declaration Type') }}<select name="declaration_type" id="customsDeclarationType" required>
                            <option value="">{{ __('Select type') }}</option>
                            @foreach ($knownDeclarationTypes as $declarationType)
                                <option value="{{ $declarationType }}" @selected($postedType === $declarationType)>{{ $declarationType }}</option>
                            @endforeach
                            <option value="__other__" @selected($customDeclarationPosted)>
                                {{ __('Other / enter custom value') }}</option>
                        </select><input type="text" name="declaration_type_custom" data-suggest="declaration_type" id="customsDeclarationTypeCustom" maxlength="40"
                            placeholder="{{ __('Enter declaration type') }}" value="{{ $customTypeValue }}"
                            @if (!$customDeclarationPosted) hidden @endif>
                        @if ($customsFormOpen && $errors->has('declaration_type'))
                            <small class="customs-field-error">{{ $errors->first('declaration_type') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Lodgement Date') }}<input name="lodgement_date" type="date" value="{{ $cv('lodgement_date') }}">
                        @if ($customsFormOpen && $errors->has('lodgement_date'))
                            <small class="customs-field-error">{{ $errors->first('lodgement_date') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Assessment Status') }}<select name="assessment_status" id="customsAssessmentStatus">
                            @foreach (['pending' => 'Pending', 'assessed' => 'Assessed', 'paid' => 'Paid'] as $value => $label)
                                <option value="{{ $value }}" @selected($cv('assessment_status', 'pending') === $value)>{{ __((string) ($label)) }}</option>
                            @endforeach
                        </select>
                        @if ($customsFormOpen && $errors->has('assessment_status'))
                            <small class="customs-field-error">{{ $errors->first('assessment_status') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Customs Value (PHP)') }}<input name="customs_value" type="number" min="0.01" step="0.01"
                            value="{{ $cv('customs_value') }}" placeholder="0.00" required>
                        @if ($customsFormOpen && $errors->has('customs_value'))
                            <small class="customs-field-error">{{ $errors->first('customs_value') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Duties and Taxes (PHP)') }}<input name="duties_taxes_amount" type="number" min="0.01" step="0.01"
                            value="{{ $cv('duties_taxes_amount') }}" placeholder="{{ __('Add when assessed') }}">
                        @if ($customsFormOpen && $errors->has('duties_taxes_amount'))
                            <small class="customs-field-error">{{ $errors->first('duties_taxes_amount') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Duties Paid Date') }}<input name="duties_paid_date" type="date" value="{{ $cv('duties_paid_date') }}">
                        @if ($customsFormOpen && $errors->has('duties_paid_date'))
                            <small class="customs-field-error">{{ $errors->first('duties_paid_date') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Clearance Date') }}<input name="clearance_date" type="date" value="{{ $cv('clearance_date') }}">
                        @if ($customsFormOpen && $errors->has('clearance_date'))
                            <small class="customs-field-error">{{ $errors->first('clearance_date') }}</small>
                        @endif
                    </label>
                    <fieldset class="customs-lane">
                        <legend>{{ __('Examination Lane') }}</legend>
                        @foreach (['green' => 'Green', 'yellow' => 'Yellow', 'orange' => 'Orange', 'red' => 'Red'] as $value => $label)
                            <label><input type="radio" name="examination_lane" value="{{ $value }}"
                                    @checked($cv('examination_lane') === $value)><span>{{ __((string) ($label)) }}</span></label>
                        @endforeach
                        <label>
                            <input type="radio" name="examination_lane" value="" @checked(blank($cv('examination_lane')))><span>{{ __('Not set') }}</span></label>
                        @if ($customsFormOpen && $errors->has('examination_lane'))
                            <small class="customs-field-error">{{ $errors->first('examination_lane') }}</small>
                        @endif
                    </fieldset>
                    <label class="customs-remarks">{{ __('Customs Remarks') }}
                        <textarea name="customs_remarks" rows="3" placeholder="{{ __('Add a note for customs processing') }}">{{ $cv('customs_remarks') }}</textarea>
                    </label>
                </div>
                <p class="customs-form-note">{{ __('Dates must follow the processing order: lodgement, duties paid, then clearance.') }}</p>
            </div>
            <footer class="customs-dialog-foot"><span>{{ __('Admin and Staff access only') }}</span>
                <div><button type="button" class="btn btn-secondary" data-customs-close>{{ __('Cancel') }}</button><button type="submit"
                        class="btn btn-primary">{{ __('Save') }}</button></div>
            </footer>
        </form>
    </dialog>

    @php
        $dv = fn(string $key, $fallback = '') => $deliveryValues[$key] ?? $fallback;
    @endphp
    <dialog class="delivery-dialog" id="deliveryDialog" aria-labelledby="deliveryDialogTitle"
        data-auto-open="{{ $deliveryFormOpen ? '1' : '0' }}">
        <form method="post" action="{{ route('shipments.delivery.save', $shipment->shipment_id) }}#delivery" id="deliveryForm"
            autocomplete="off" novalidate>
            @csrf
            <input type="hidden" name="_form" value="delivery">
            <input type="hidden" name="delivery_id" value="{{ $dv('delivery_id') }}">
            <header class="delivery-dialog-head">
                <div>
                    <h2 id="deliveryDialogTitle">{{ __('Edit Delivery Details') }}</h2>
                    <p>{{ $shipment->reference_no }} · {{ $shipment->client?->client_name }}</p>
                </div><button type="button" data-delivery-close aria-label="{{ __('Close') }}">&times;</button>
            </header>
            <div class="delivery-dialog-body">
                @if ($deliveryFormOpen)
                    <div class="delivery-form-error" role="alert">{{ $errors->first() }}</div>
                @endif
                @php
                    $failure = $delivery?->pendingFailure();
                    $isAdmin = auth()->user()->role === 'admin';
                    // Open deliveries per driver, so the office can see who is already busy.
                    $driverLoad = \App\Models\Delivery::query()->whereIn('status', ['scheduled', 'in_transit'])->whereNotNull('driver_user_id')
                        ->when($delivery, fn ($q) => $q->where('delivery_id', '<>', $delivery->delivery_id))
                        ->whereHas('shipment', fn ($q) => $q->whereNull('archived_at'))
                        ->get(['driver_user_id', 'scheduled_date'])->groupBy('driver_user_id')
                        ->map(fn ($rows) => $rows->map(fn ($r) => $r->scheduled_date?->format('Y-m-d') ?? '')->countBy()->all());
                    $driverAccounts = \App\Models\User::query()->where('role', 'driver')->where('status', 'active')->orderBy('full_name')->get(['user_id', 'full_name', 'phone', 'trucking_company', 'plate_no']);
                    $clientRecord = $shipment->client;
                    $savedAddresses = $clientRecord ? $clientRecord->addresses()->get() : collect();
                @endphp
                @if ($failure)
                    <div class="delivery-form-error delivery-failed-note" role="status">
                        {{ __('Last attempt failed on :date: :reason.', ['date' => $failure->created_at->translatedFormat('M j, g:i A'), 'reason' => __($failure->reasonLabel() ?? '')]) }}
                        @if ($failure->note) “{{ $failure->note }}” @endif
                        {{ __('Pick a new date and save to send the driver again.') }}
                    </div>
                @endif
                <div class="delivery-form-grid" data-client-address="{{ $clientRecord?->address }}" data-client-contact="{{ $clientRecord?->contact_person }}"
                    data-client-phone="{{ $clientRecord?->phone }}" data-is-admin="{{ $isAdmin ? '1' : '0' }}">
                    <label class="delivery-wide">{{ __('Driver account (app)') }}<select name="driver_user_id" data-driver-account>
                            <option value="">{{ __('None: outside trucker, no driver app') }}</option>
                            @foreach ($driverAccounts as $driverAccount)
                                <option value="{{ $driverAccount->user_id }}" data-name="{{ $driverAccount->full_name }}" data-trucker="{{ $driverAccount->trucking_company }}"
                                    data-plate="{{ $driverAccount->plate_no }}" data-load='@json($driverLoad[$driverAccount->user_id] ?? (object) [])'
                                    @selected((string) $dv('driver_user_id') === (string) $driverAccount->user_id)>{{ $driverAccount->full_name }}{{ $driverAccount->plate_no ? ' · '.$driverAccount->plate_no : '' }}</option>
                            @endforeach
                        </select><small class="hint" data-driver-load></small></label>
                    <label>{{ __('Trucking Company') }}<input name="trucker" type="text" data-suggest="trucker" maxlength="100" value="{{ $dv('trucker') }}"
                            placeholder="{{ __('Trucking company') }}" data-from-driver></label>
                    <label>{{ __('Driver Name') }}<input name="driver_name" type="text" data-suggest="driver_name" maxlength="100" value="{{ $dv('driver_name') }}"
                            placeholder="{{ __('Driver name') }}" data-from-driver></label>
                    <label>{{ __('Plate No.') }}<input name="plate_no" type="text" data-suggest="plate_no" maxlength="20" autocapitalize="characters"
                            pattern="[A-Za-z]{3}[ \-]?[0-9]{3,4}" title="{{ __('LTO plate: 3 letters and 3 or 4 numbers, e.g. ABC 1234') }}"
                            placeholder="ABC 1234" value="{{ $dv('plate_no') }}" data-from-driver></label>
                    <button type="button" class="link-button" data-driver-unlock hidden>{{ __('Edit truck details') }}</button>
                    <div class="delivery-schedule delivery-wide">
                        <label><span>{{ __('Delivery Date') }} <span class="req" aria-hidden="true">*</span></span><input name="scheduled_date" type="date" value="{{ $dv('scheduled_date') }}"></label>
                        <label>{{ __('Arrive from') }}<input name="scheduled_time" type="time" value="{{ $dv('scheduled_time') }}"></label>
                        <label>{{ __('Arrive by · Optional') }}<input name="scheduled_time_end" type="time" value="{{ $dv('scheduled_time_end') }}"></label>
                    </div>
                    <input type="hidden" name="client_address_id" value="{{ $dv('client_address_id') }}">
                    @if ($savedAddresses->isNotEmpty())
                        <label class="delivery-wide">{{ __("Client's delivery address") }}
                            <select data-saved-address data-addresses='@json($savedAddresses->map->toFormArray()->values())'>
                                @foreach ($savedAddresses as $saved)
                                    <option value="{{ $saved->address_id }}">{{ $saved->label }}{{ $saved->is_default ? ' ('.__('default').')' : '' }} · {{ \Illuminate\Support\Str::limit($saved->fullAddress(), 60) }}</option>
                                @endforeach
                                <option value="">{{ __('Another address (type it below)') }}</option>
                            </select>
                            <small class="hint" data-saved-address-hint></small></label>
                    @else
                        <p class="delivery-wide hint">{{ __('This client has not saved a delivery address with a map pin yet. They are asked to add one when they sign in.') }}</p>
                    @endif
                    <label>{{ __('House / Unit No.') }}<input name="delivery_house_no" type="text" maxlength="50"
                            value="{{ $dv('delivery_house_no') }}" placeholder="{{ __('e.g. Unit 3, Lot 12') }}"></label>
                    <label>{{ __('Street') }}<input name="delivery_street" type="text" maxlength="100"
                            value="{{ $dv('delivery_street') }}" placeholder="{{ __('e.g. Rizal Street') }}"></label>
                    <label class="delivery-wide delivery-address">{{ __('Barangay, Town, Province') }}
                        <textarea name="delivery_address" rows="2" maxlength="255"
                            placeholder="{{ __('Type barangay or town (e.g. Santol, Mataasnakahoy)') }}"
                            data-suggest-url="{{ route('locations.search') }}">{{ $dv('delivery_address') }}</textarea>
                        <small class="hint"><a href="#" target="_blank" rel="noopener" data-map-check>{{ __('Check this address on the map') }}</a>
                            · {{ __('The driver navigates to this address.') }}</small>
                    </label>
                    <label>{{ __('Receiving Contact · Name') }}<input name="contact_name" type="text" maxlength="100"
                            value="{{ $dv('contact_name') }}" placeholder="{{ __('Who receives the cargo') }}"></label>
                    <label>{{ __('Receiving Contact · Phone') }}<input name="contact_phone" type="tel" maxlength="30"
                            value="{{ $dv('contact_phone') }}" placeholder="{{ __('Mobile number') }}"></label>
                    <label class="delivery-wide">{{ __('Instructions for the driver · Optional') }}<input name="driver_notes" type="text" maxlength="300"
                            value="{{ $dv('driver_notes') }}" placeholder="{{ __('e.g. Call 30 minutes before arrival. Gate pass at the guardhouse.') }}"></label>
                    @if ($shipment->containers->count() > 1)
                        <fieldset class="delivery-wide delivery-containers">
                            <legend>{{ __('Containers on this truck') }} <small>{{ __('· leave all unticked for every container') }}</small></legend>
                            @foreach ($shipment->containers as $container)
                                <label class="check"><input type="checkbox" name="container_ids[]" value="{{ $container->container_id }}"
                                        @checked(in_array($container->container_id, array_map('intval', (array) $dv('container_ids', [])), true))>
                                    {{ $container->container_no }}{{ $container->size_type ? ' · '.$container->size_type : '' }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                    <fieldset class="delivery-status">
                        <legend>{{ __('Delivery Status') }}</legend>
                        @foreach ($truckStatus as $value => [$label, $color])
                            <label data-status-option="{{ $value }}"><input type="radio" name="status" value="{{ $value }}"
                                    @checked($dv('status', 'scheduled') === $value)><span>{{ __((string) ($label)) }}</span></label>
                        @endforeach
                        <small class="hint" data-status-hint hidden>{{ __('The driver sets On the way and Delivered from the driver app, with the proof of delivery.') }}</small>
                    </fieldset>
                    <label class="delivery-wide" id="deliveredDateField">{{ __('Delivered Date') }}<input name="delivered_date" type="date"
                            value="{{ $dv('delivered_date') }}"></label>
                </div>
            </div>
            <footer class="delivery-dialog-foot"><span id="deliverySavingNote"></span>
                <div><button type="button" class="btn btn-secondary" data-delivery-close>{{ __('Cancel') }}</button><button type="submit"
                        class="btn btn-primary" id="deliverySave">{{ __('Save') }}</button></div>
            </footer>
        </form>
    </dialog>

    <dialog class="dlg cd-request-dialog" id="requestDocDialog" aria-labelledby="requestDocTitle">
        <form method="post" action="{{ route('documents.request', $shipment->shipment_id) }}">
            @csrf
            <header class="assign-detail-head">
                <div>
                    <h2 id="requestDocTitle">{{ __('Request a document from the client') }}</h2>
                    <p>{{ $shipment->reference_no }} · {{ $shipment->client?->client_name }}</p>
                </div><button type="button" data-close-request aria-label="{{ __('Close') }}">&times;</button>
            </header>
            <label id="requestDocOne">{{ __('Document') }}<select name="doc_type" id="requestDocType" required>
                    @foreach (app(\App\Services\ShipmentDocumentService::class)->catalog() as $slot)
                        <option value="{{ $slot['label'] }}">{{ __((string) ($slot['label'])) }}</option>
                    @endforeach
                </select></label>
            {{-- Shown instead of the single choice when "Request missing files" opens this dialog --}}
            <fieldset class="request-many" id="requestDocMany" hidden disabled>
                <legend>{{ __('Documents to request') }}</legend>
                <div id="requestDocManyList"></div>
            </fieldset>
            <label><span class="req-lbl">{{ __('Due date') }} <span class="optional-mark">{{ __('(optional)') }}</span></span><input type="date" name="due_date"
                    min="{{ now()->toDateString() }}"></label>
            <label><span class="req-lbl">{{ __('Note to the client') }} <span class="optional-mark">{{ __('(optional)') }}</span></span>
                <textarea name="note" rows="3" maxlength="255" placeholder="{{ __('e.g. Please upload the signed copy') }}"></textarea>
            </label>
            <p class="soft-text small">{{ __('The client is notified and sees this on their dashboard until they upload it and you accept it.') }}</p>
            <div class="dlg-actions"><button type="button" class="btn btn-secondary" data-close-request>{{ __('Cancel') }}</button><button
                    type="submit" class="btn btn-primary">{{ __('Send request') }}</button></div>
        </form>
    </dialog>

    <dialog class="audit-drawer" id="auditDialog" aria-labelledby="auditTitle" data-shipment-id="{{ $shipment->shipment_id }}"
        data-endpoint="{{ url('/shipment-management/shipment_audit.php') }}">
        <header class="audit-drawer-head">
            <div>
                <h2 id="auditTitle">{{ __('Audit Trail') }}, {{ $shipment->reference_no }}</h2>
                <p>{{ $role === 'admin' ? __('Admin activity log') : __('Shipment activity log') }} · {{ __('Newest first') }}</p>
            </div><button type="button" data-audit-close aria-label="{{ __('Close audit trail') }}">&times;</button>
        </header>
        <nav class="audit-filters" aria-label="{{ __('Filter shipment activity') }}" role="tablist">
            <button type="button" class="active" role="tab" aria-selected="true" data-audit-filter="all">{{ __('All') }}</button>
            <button type="button" role="tab" aria-selected="false" data-audit-filter="status">{{ __('Status') }}</button>
            <button type="button" role="tab" aria-selected="false" data-audit-filter="documents">{{ __('Documents') }}</button>
            <button type="button" role="tab" aria-selected="false" data-audit-filter="edits">{{ __('Edits') }}</button>
        </nav>
        <section class="audit-drawer-content" id="auditList" aria-live="polite">
            <p class="audit-loading">{{ __('Loading shipment activity…') }}</p>
        </section>
        <div class="audit-empty" id="auditEmpty" hidden><span aria-hidden="true">◷</span><strong>{{ __('No activity yet.') }}</strong>
            <p>{{ __('Recorded shipment activity will appear here.') }}</p>
        </div>
        <p class="audit-error" id="auditError" hidden role="alert"></p>
        <footer class="audit-drawer-foot"><button type="button" id="auditLoadMore" hidden>{{ __('Load more') }}</button></footer>
    </dialog>
</x-app-layout>

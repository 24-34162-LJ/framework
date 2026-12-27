{{--
    FILE PURPOSE
    File   : resources/views/client/shipments/show.blade.php
    Feature: Client portal
    Purpose: Client shipment details page (read-only).
--}}

@php
    $typeMode = ucfirst((string) $shipment->transaction_type) . ' · ' . ucfirst((string) $shipment->mode);
    $movementLabel = $shipment->mode === 'land' ? 'Truck Plate' : ($shipment->mode === 'air' ? 'Airline / Flight' : 'Vessel / Voyage');
    $route =
        filled($shipment->port_of_loading) || filled($shipment->port_of_discharge)
            ? ($shipment->port_of_loading ?: '—') . ' → ' . ($shipment->port_of_discharge ?: '—')
            : '—';
    $containers = $shipment->containers;
    $truckStatus = [
        'scheduled' => ['Scheduled', 'amber'],
        'in_transit' => ['In Transit', 'teal'],
        'delivered' => ['Delivered', 'green'],
        'cancelled' => ['Cancelled', 'red'],
    ];
    $schedule = $delivery?->scheduled_date
        ? $delivery->scheduled_date->translatedFormat('M d, Y') .
            ($delivery->timeLabel() ? ' · ' . $delivery->timeLabel() : '')
        : '—';
    $driverVehicle = $delivery
        ? (collect([trim((string) $delivery->driver_name), trim((string) $delivery->plate_no)])
            ->filter()
            ->implode(' · ') ?:
        'To be assigned')
        : 'To be assigned';
    $billingNo = $bills->count() === 1 ? $bills->first()->billing_no : $bills->count() . ' invoices';
    $assessmentColor = $customs
        ? ['pending' => 'amber', 'assessed' => 'blue', 'paid' => 'green'][$customs->assessment_status] ?? 'blue'
        : 'blue';
    $customsSummary = $customs
        ? ucfirst((string) $customs->assessment_status) .
            ' assessment · ' .
            ($customs->examination_lane ? ucfirst((string) $customs->examination_lane) . ' lane' : 'Lane not assigned') .
            ' · ' .
            ($customs->clearance_date ? $customs->clearance_date->translatedFormat('M d, Y') : 'Awaiting clearance')
        : 'Status not available yet';
    $deliverySummary = $delivery
        ? ($delivery->trucker ?: '—') . ' · ' . ($truckStatus[$delivery->status][0] ?? 'Scheduled') . ' · ' . $schedule
        : 'Not yet scheduled';
    $fmt = fn($date) => $date ? \Illuminate\Support\Carbon::parse($date)->translatedFormat('M d, Y') : '—';
@endphp
<x-app-layout :title="$shipment->reference_no . ' | ' . __('Shipment Details')" active="shipments" :breadcrumbs="[['Dashboard', route('client.dashboard')], ['My Shipments', route('client.shipments')], ['Shipment Details', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/clint_shipment.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipment_details.css') }}?v=38" rel="stylesheet">
        <link href="{{ asset('assets/css/shipment_status.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/client_documents.css') }}?v=22" rel="stylesheet">
        <link href="{{ asset('assets/css/client_motion.css') }}?v=1" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/clint_shipment.js') }}?v=2" defer></script>
        <script src="{{ asset('assets/js/shipment_details.js') }}?v=16" defer></script>
        <script src="{{ asset('assets/js/auto_refresh.js') }}?v=2" data-version-url="{{ route('shipments.version', $shipment->shipment_id, false) }}" defer></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" defer></script>
        <script src="{{ asset('assets/js/client_documents.js') }}?v=5" defer></script>
        <script src="{{ asset('assets/js/client_motion.js') }}?v=1" defer></script>
    @endpush

    <div class="page shipment-details-page client-shipment-details">
        <div class="page-head">
            <div>
                <h1 class="shipment-title">{{ $shipment->reference_no }} <span
                        class="badge badge-{{ $statusClass }}">{{ __((string) ($statusLabel)) }}</span></h1>
                <p class="shipment-sub">{{ $typeMode }}{{ filled($shipment->bl_awb_no) ? ' · ' . $shipment->bl_awb_no : '' }} · {{ $route }}</p>
            </div>
            <div class="head-buttons">
                <a class="btn btn-secondary" href="{{ route('client.shipments') }}">{{ __('← Back to My Shipments') }}</a>
                @if ($documents->isNotEmpty())
                    <a class="btn btn-secondary" href="{{ route('shipments.documents.download-all', $shipment->shipment_id) }}">{{ __('Download Documents') }}</a>
                @else
                    <span class="btn btn-secondary is-disabled" aria-disabled="true" title="{{ __('No documents available yet') }}">{{ __('Download Documents') }}</span>
                @endif
            </div>
        </div>

        @if (session('success'))
            <p class="flash" role="status">{{ session('success') }}</p>
        @endif

        {{-- Only what the client can act on; hidden when there is nothing to do --}}
        @if (!empty($clientActions))
            <section class="fcard consistency-card client-actions" aria-labelledby="clientActionsTitle">
                <header class="consistency-head">
                    <h2 class="consistency-title" id="clientActionsTitle">{{ __('Action needed from you') }}</h2>
                    <span class="consistency-sum">{{ count($clientActions) }} {{ count($clientActions) === 1 ? 'item' : 'items' }}</span>
                </header>
                <ul class="consistency-list">
                    @foreach ($clientActions as $action)
                        <li class="is-issue client-action-{{ $action['kind'] }}">
                            <span class="consistency-mark" aria-hidden="true">!</span>
                            <div class="client-action-body">
                                <div>
                                    <strong>{{ __((string) ($action['title'])) }}</strong>
                                    <p>{{ $action['text'] }}</p>
                                </div>
                                @if ($action['url'])
                                    <a class="btn btn-secondary" href="{{ $action['url'] }}">{{ $action['action'] }}</a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="fcard stepper-card" aria-label="{{ __('Shipment stages') }}">
            <ol class="stepper">
                @foreach (array_filter($progress['items'], fn(array $item): bool => $item['kind'] === 'stage') as $item)
                    <li class="step step-{{ $item['state'] }}" style="--i: {{ $loop->index }}"><span class="step-dot">
                            @if ($item['state'] === 'done')
                                <svg class="cm-check" viewBox="0 0 16 16" aria-hidden="true">
                                    <path d="m4 8.4 2.6 2.6L12 5.4" pathLength="1" />
                                </svg>
                            @endif
                        </span>
                        <span class="step-text"><span class="step-label">{{ __((string) ($item['label'])) }}</span><span
                                class="step-date">{{ $item['short'] }}</span></span>
                    </li>
                @endforeach
            </ol>
        </section>

        <div class="shipment-tabs" id="shipmentTabs" role="tablist" aria-label="{{ __('Shipment sections') }}" data-shipment-id="{{ $shipment->shipment_id }}" hidden></div>
        <div class="cols">
            <div class="col-left">
                <section data-tab="{{ __('Overview') }}" class="fcard collapse-card is-expanded" id="overview">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Shipment Information') }}</h2>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="clientShipmentInfoMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="clientShipmentInfoMore">
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Shipment Date') }}</div>
                                <div class="val">{{ $fmt($shipment->created_at) }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Last Updated') }}</div>
                                <div class="val">{{ $fmt($lastUpdated) }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Type · Mode') }}</div>
                                <div class="val">{{ $typeMode }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('B/L Number') }}</div>
                                <div class="val">{{ $shipment->bl_awb_no ?: '—' }}</div>
                            </div>
                        </div>
                        <div class="dfield">
                            <div class="lbl">{{ __('Route') }}</div>
                            <div class="val">{{ $route }}</div>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Overview') }}" class="fcard collapse-card is-expanded" id="key-dates">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Key Dates') }}</h2>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="clientKeyDatesMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="clientKeyDatesMore">
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Estimated Arrival (ETA)') }}</div>
                                <div class="val">{{ $fmt($shipment->eta_date) }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('First Free Day') }}</div>
                                <div class="val">{{ $fmt($shipment->first_free_day) }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Delivery Due Date') }}</div>
                                <div class="val">{{ $fmt($shipment->delivery_due_date) }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Actual Arrival') }}</div>
                                <div class="val">{{ $fmt($shipment->actual_arrival_date) }}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Cargo & Invoice') }}" class="fcard collapse-card is-expanded" id="cargo">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Cargo and Route') }}</h2>
                            <p>{{ $typeMode }} · {{ $route }}</p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="cargoMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="cargoMore">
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
                                <div class="lbl">{{ $movementLabel }}</div>
                                <div class="val">{{ $shipment->vessel_or_flight ?: '—' }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('HS Code') }}</div>
                                <div class="val">{{ $shipment->hs_code ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Packages') }}</div>
                                <div class="val">{{ $shipment->total_packages ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Gross Weight · CBM') }}</div>
                                <div class="val">{{ $shipment->total_gross_weight ?? '—' }} {{ __('kg') }} ·
                                    {{ $shipment->measurement_cbm ?? '—' }} {{ __('CBM') }}</div>
                            </div>
                        </div>
                        <div class="field-row">
                            <div class="dfield">
                                <div class="lbl">{{ __('Incoterm') }}</div>
                                <div class="val">{{ $shipment->incoterm ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Invoice No.') }}</div>
                                <div class="val">{{ $shipment->invoice_no ?: '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Currency') }}</div>
                                <div class="val">{{ $shipment->currency ?: '—' }}</div>
                            </div>
                        </div>
                        <div class="field-row field-row-3">
                            <div class="dfield">
                                <div class="lbl">{{ __('Invoice Value') }}</div>
                                <div class="val">{{ $shipment->invoice_value ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Freight Amount') }}</div>
                                <div class="val">{{ $shipment->freight_amount ?? '—' }}</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('FOB Value') }}</div>
                                <div class="val">{{ $shipment->fob_value ?? '—' }}</div>
                            </div>
                        </div>
                    </div>
                </section>

                <section data-tab="{{ __('Cargo & Invoice') }}" class="fcard collapse-card is-expanded" id="container-list">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Containers') }}</h2>
                            <p>{{ $containers->count() }} {{ $containers->count() === 1 ? 'container' : 'containers' }}@if ($containers->isNotEmpty())
                                    · {{ $containers->first()->size_type ?: '—' }} · {{ $containers->first()->container_no ?: '—' }}
                                @endif
                            </p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="clientContainersMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="clientContainersMore">
                        @if ($containers->isNotEmpty())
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
                                        @foreach ($containers as $container)
                                            <tr>
                                                <td>{{ $container->container_no }}</td>
                                                <td>{{ $container->seal_no ?: '—' }}</td>
                                                <td>{{ $container->size_type ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="empty-containers"><span aria-hidden="true">□</span><span>{{ __('No containers for this') }}
                                    {{ strtolower((string) $shipment->mode) }} {{ __('shipment.') }}</span></div>
                        @endif
                    </div>
                </section>

                <section data-tab="{{ __('Customs') }}" class="fcard collapse-card is-expanded" id="customs">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Customs Status') }}</h2>
                            <p>{{ $customsSummary }}</p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="clientCustomsMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="clientCustomsMore">
                        @if ($customs)
                            <div class="field-row field-row-3">
                                <div class="dfield">
                                    <div class="lbl">{{ __('Assessment Status') }}</div>
                                    <div class="val"><span
                                            class="badge badge-{{ $assessmentColor }}">{{ ucfirst((string) $customs->assessment_status) }}</span>
                                    </div>
                                </div>
                                <div class="dfield">
                                    <div class="lbl">{{ __('Examination Lane') }}</div>
                                    <div class="val">
                                        {{ $customs->examination_lane ? ucfirst((string) $customs->examination_lane) : __('Not assigned') }}
                                    </div>
                                </div>
                                <div class="dfield">
                                    <div class="lbl">{{ __('Clearance Date') }}</div>
                                    <div class="val">{{ $fmt($customs->clearance_date) }}</div>
                                </div>
                            </div>
                        @else
                            <p class="soft-text">{{ __('No customs details yet.') }}</p>
                        @endif
                    </div>
                </section>

                <section data-tab="{{ __('Documents') }}" class="fcard collapse-card is-expanded" id="documents">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Documents') }}</h2>
                            <p>{{ $documents->count() }} {{ $documents->count() === 1 ? 'document' : 'documents' }}
                                @if ($documentRequests->isNotEmpty())
                                    <span class="cd-pill cd-pill-request">{{ $documentRequests->count() }} {{ __('requested from you') }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="collapse-actions"><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                                aria-controls="clientDocumentsMore">{{ __('Show less') }}</button>
                            @if ($canUpload)
                                <button type="button" class="link" data-client-upload="">{{ __('Upload document') }}</button>
                            @endif
                        </div>
                    </div>
                    <div class="collapse-body" id="clientDocumentsMore">
                        @if ($documentRequests->isNotEmpty())
                            @php
                                $requestsDone = $documentRequests->filter(fn ($r) => $r->fulfilled_document_id)->count();
                                $requestsTotal = $documentRequests->count();
                            @endphp
                            {{-- Requested by staff: a plain checklist. A row is done once its file is uploaded. --}}
                            <section class="cd-requests" aria-labelledby="cdRequestsTitle">
                                <header class="cd-requests-head">
                                    <h3 id="cdRequestsTitle">{{ __('Requested by our team') }}</h3>
                                    <span class="cd-requests-count">{{ __(':done of :total uploaded', ['done' => $requestsDone, 'total' => $requestsTotal]) }}</span>
                                </header>
                                <ul class="cd-requests-list">
                                    @foreach ($documentRequests as $documentRequest)
                                        @php $done = (bool) $documentRequest->fulfilled_document_id; @endphp
                                        <li class="{{ $done ? 'is-done' : '' }} {{ !$done && $documentRequest->isOverdue() ? 'is-overdue' : '' }}">
                                            <span class="cd-req-mark" aria-hidden="true"></span>
                                            <div class="cd-req-body">
                                                <span class="cd-req-name">{{ __((string) ($documentRequest->doc_type)) }}</span>
                                                @if ($done)
                                                    <span class="cd-req-meta">{{ __('Uploaded · waiting for review') }}</span>
                                                @elseif ($documentRequest->due_date)
                                                    <span class="cd-req-meta">{{ $documentRequest->isOverdue() ? __('Overdue · was due :date', ['date' => $documentRequest->due_date->translatedFormat('M d, Y')]) : __('Due :date', ['date' => $documentRequest->due_date->translatedFormat('M d, Y')]) }}</span>
                                                @endif
                                                @if ($documentRequest->note)
                                                    <span class="cd-req-note">“{{ $documentRequest->note }}”</span>
                                                @endif
                                            </div>
                                            @if ($canUpload && !$done)
                                                <button type="button" class="cd-req-upload"
                                                    data-client-upload="{{ $documentRequest->doc_type }}"
                                                    aria-label="{{ __('Upload :type', ['type' => $documentRequest->doc_type]) }}">{{ __('Upload') }}</button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif
                        <div class="doc-slots">
                            @foreach (app(\App\Services\ShipmentDocumentService::class)->groups($documents) as $groupName => $groupDocuments)
                                <section class="doc-slot" aria-label="{{ $groupName }}" data-more="10">
                                    <h3>{{ $groupName }}@if ($groupDocuments->count() > 1)
                                            <small>{{ $groupDocuments->count() }} {{ __('files') }}</small>
                                        @endif
                                    </h3>
                                    @foreach ($groupDocuments as $document)
                                        @php($status = $document->review_status ?? 'accepted')
                                        @php($mine = ($document->source ?? 'staff') === 'client')
                                        <div class="doc-file">
                                            <div class="doc-file-info">
                                                <strong>{{ $document->original_name ?: basename((string) $document->file_path) }}</strong>
                                                <small>{{ $mine ? __('Uploaded by you') : __('From Astra Cargo') }} ·
                                                    {{ $fmt($document->uploaded_at) }}</small>
                                            </div>
                                            <div class="doc-file-status">
                                                @if ($mine)
                                                    <span
                                                        class="cd-status cd-status-{{ $status }}">{{ ['pending' => 'Waiting for review', 'accepted' => 'Accepted', 'rejected' => 'Rejected'][$status] ?? ucfirst($status) }}</span>
                                                @endif
                                                @if ($status === 'rejected' && $document->review_note)
                                                    <small class="cd-ai-warn">{{ __('Reason') }}: {{ $document->review_note }}</small>
                                                @endif
                                            </div>
                                        <div class="document-actions">
                                            <a class="btn-sm btn-sm-view" target="_blank" rel="noopener"
                                                href="{{ route('shipments.documents.download', ['documentId' => $document->document_id, 'view' => 1]) }}">{{ __('View') }}</a>
                                            <a class="btn-sm"
                                                href="{{ route('shipments.documents.download', $document->document_id) }}">{{ __('Download') }}</a>
                                            @if ($mine && $canUpload && $status !== 'accepted')
                                                <button type="button" class="btn-sm" data-client-upload="{{ $document->doc_type }}"
                                                    data-replaces="{{ $document->document_id }}">{{ $status === 'rejected' ? __('Upload again') : __('Replace') }}</button>
                                            @endif
                                            @if ($mine && $status === 'pending')
                                                <form method="post"
                                                    action="{{ route('client.documents.withdraw', $document->document_id) }}"
                                                    class="cd-inline-form"
                                                    onsubmit="return confirm('Withdraw this upload? It has not been reviewed yet.')">@csrf
                                                    @method('DELETE')<button type="submit" class="link cd-link-muted">{{ __('Withdraw') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                        </div>
                                    @endforeach
                                </section>
                            @endforeach
                            @if ($canUpload)
                                <button type="button" class="doc-slot-add" data-client-upload="">{{ __('+ Add new file') }}</button>
                            @elseif ($documents->isEmpty())
                                <p class="soft-text">{{ __('No documents are available yet.') }}</p>
                            @endif
                        </div>
                        <p class="soft-text small">
                            {{ $canUpload ? __('Your uploads are reviewed by our team before they are accepted. PDF, JPG, PNG, XLS or XLSX · up to 10 MB.') : __('This shipment is closed, so documents can no longer be uploaded.') }}
                        </p>
                    </div>
                </section>

                <?php
                    // One plain sentence for the client instead of a status badge plus a summary line.
                    $deliveryHeadline = match (true) {
                        ! $delivery => __('Delivery will be arranged once your cargo is released.'),
                        $delivery->status === 'delivered' => $delivery->delivered_date
                            ? __('Delivered on :date', ['date' => $fmt($delivery->delivered_date)]) : __('Delivered'),
                        $delivery->status === 'in_transit' && $delivery->arrived_at => __('The truck has arrived at your address'),
                        $delivery->status === 'in_transit' => $delivery->eta_at
                            ? __('On the way to you · arriving about :time', ['time' => $delivery->eta_at->format('g:i A')]) : __('On the way to you'),
                        $delivery->status === 'cancelled' => __('This delivery was cancelled'),
                        default => __('Pickup scheduled for :when', ['when' => $schedule]),
                    };
                ?>
                <section data-tab="{{ __('Delivery') }}" class="fcard collapse-card is-expanded client-delivery" id="delivery">
                    <div class="collapse-head">
                        <div class="collapse-head-text">
                            <h2 class="card-title">{{ __('Delivery') }}</h2>
                            <p class="client-delivery-status">{{ $deliveryHeadline }}</p>
                        </div><button class="collapse-toggle" type="button" data-collapse aria-expanded="true"
                            aria-controls="deliveryMore">{{ __('Show less') }}</button>
                    </div>
                    <div class="collapse-body" id="deliveryMore">
                        @if ($delivery)
                            <dl class="client-delivery-facts">
                                <div>
                                    <dt>{{ __('Deliver to') }}</dt>
                                    <dd>{{ $delivery->delivery_address ?: '—' }}
                                        @if ($delivery->receiving_contact)
                                            <span>{{ __('Contact: :who', ['who' => $delivery->receiving_contact]) }}</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt>{{ __('Trucker') }}</dt>
                                    <dd>{{ $delivery->trucker ?: '—' }}
                                        @if (filled($driverVehicle) && $driverVehicle !== '—')
                                            <span>{{ $driverVehicle }}</span>
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt>{{ __('Pickup') }}</dt>
                                    <dd>{{ $schedule }}</dd>
                                </div>
                                <div>
                                    <dt>{{ __('Delivered') }}</dt>
                                    <dd>{{ $delivery->delivered_date ? $fmt($delivery->delivered_date) : __('Not yet') }}</dd>
                                </div>
                            </dl>
                            @include('shipments._delivery_map', ['delivery' => $delivery, 'audience' => 'client'])
                            @include('shipments._delivery_proof', ['delivery' => $delivery])
                            @include('shipments._delivery_confirmation', ['delivery' => $delivery])
                        @endif
                    </div>
                </section>
            </div>

            <aside class="col-right">
                <section data-tab="{{ __('Billing') }}" class="fcard" id="billing">
                    <div class="card-head">
                        <h2 class="card-title">{{ __('Billing Summary') }}</h2>
                        @if ($bills->isNotEmpty())
                            <span class="soft-text small">{{ $billingNo }}</span>
                        @endif
                    </div>
                    @if ($bills->isNotEmpty())
                        <div class="field-row field-row-3">
                            <div class="dfield">
                                <div class="lbl">{{ __('Amount Due') }}</div>
                                <div class="val">@money($totalDue)</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Amount Paid') }}</div>
                                <div class="val">@money($totalPaid)</div>
                            </div>
                            <div class="dfield">
                                <div class="lbl">{{ __('Payment Status') }}</div>
                                <div class="val"><span class="badge badge-{{ $paymentStatus[1] }}">{{ $paymentStatus[0] }}</span>
                                </div>
                            </div>
                        </div>
                    @else
                        <p class="soft-text">{{ __('No billing has been issued for this shipment yet.') }}</p>
                    @endif
                </section>

                <section data-tab="{{ __('History') }}" class="fcard progress" id="progress">
                    <div class="card-head">
                        <h2 class="card-title">{{ __('Shipment Progress') }}</h2>
                    </div>
                    <ol class="timeline">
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
            </aside>
        </div>
    </div>

    @if ($canUpload)
        <dialog class="dlg cd-upload-dialog" id="clientUploadDialog" aria-labelledby="clientUploadTitle"
            data-endpoint="{{ route('client.shipments.documents.upload', $shipment->shipment_id) }}">
            <form id="clientUploadForm" enctype="multipart/form-data" novalidate>
                <input type="hidden" name="replaces_document_id" id="cuReplaces">
                <header class="assign-detail-head">
                    <div>
                        <h2 id="clientUploadTitle">{{ __('Upload a document') }}</h2>
                        <p>{{ $shipment->reference_no }} · {{ __('reviewed by our team before it counts') }}</p>
                    </div><button type="button" data-cu-close aria-label="{{ __('Close') }}">&times;</button>
                </header>
                <label>{{ __('Document type') }}<select name="doc_type" id="cuType" required>
                        @foreach ($documentCatalog as $slot)
                            <option value="{{ $slot['label'] }}">{{ __((string) ($slot['label'])) }}</option>
                        @endforeach
                    </select></label>
                <div class="cd-file-pick">
                    <label class="cd-drop" id="cuDrop"><input type="file" id="cuFile"
                            accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx"><strong>{{ __('Choose a file or drag it here') }}</strong><span>{{ __('PDF, JPG, PNG, XLS, XLSX · up to 10 MB') }}</span></label>
                    <label class="btn btn-secondary cd-camera">{{ __('Take photos') }}<input type="file" id="cuCamera" accept="image/*"
                            capture="environment" multiple></label>
                </div>
                <div class="cd-photos" id="cuPhotos" hidden>
                    <p><strong id="cuPhotoCount">{{ __('0 photos') }}</strong> {{ __('· they will be saved as one PDF') }}</p>
                    <div class="cd-thumbs" id="cuThumbs"></div><button type="button" class="link" id="cuPhotosClear">{{ __('Clear photos') }}</button>
                </div>
                <p class="cd-chosen" id="cuChosen" hidden></p>
                <label><span>{{ __('Note for our team') }} <span class="optional-mark">{{ __('(optional)') }}</span></span><input type="text" name="remarks"
                        maxlength="255" placeholder="{{ __('e.g. Signed copy') }}"></label>
                <p class="cd-message" id="cuMessage" role="status" hidden></p>
                <div class="cd-progress" id="cuProgress" hidden><span id="cuProgressBar"></span></div>
                <div class="dlg-actions"><button type="button" class="btn btn-secondary" data-cu-close>{{ __('Cancel') }}</button><button
                        type="submit" class="btn btn-primary" id="cuSubmit" disabled>{{ __('Upload') }}</button></div>
            </form>
        </dialog>
    @endif
</x-app-layout>

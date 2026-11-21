{{--
    FILE PURPOSE
    File   : resources/views/client/shipment-requests/index.blade.php
    Feature: Shipment requests
    Purpose: Client page to send and track shipment requests.
--}}

<x-app-layout title="Shipment Requests" active="shipment_requests" :breadcrumbs="[['Dashboard', route('client.dashboard')], ['Shipment Requests', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/clint_shipment.css') }}?v=9" rel="stylesheet">
        <link href="{{ asset('assets/css/client_documents.css') }}?v=16" rel="stylesheet">
        <link href="{{ asset('assets/css/client_motion.css') }}?v=1" rel="stylesheet">
        <link href="{{ asset('assets/css/queue_tiles.css') }}?v=2" rel="stylesheet">
        <link href="{{ asset('assets/css/client_requests.css') }}?v=3" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/client_documents.js') }}?v=3" defer></script>
        <script src="{{ asset('assets/js/client_motion.js') }}?v=1" defer></script>
    @endpush

    <div class="page sr-page">
        <header class="page-head">
            <div>
                <h1>Shipment Requests</h1>
                <p class="sub">Send us your shipping documents and we will create the shipment for you.</p>
            </div><a class="btn btn-secondary" href="{{ route('client.shipments') }}">My Shipments</a>
        </header>
        @if (session('success'))
            <p class="flash" role="status">{{ session('success') }}</p>
        @endif

        <div class="srq-layout">
            <section class="fcard srq-compose" aria-labelledby="srqNewHeading">
                <h2 class="srq-title" id="srqNewHeading">Send a new request</h2>
                <form class="srq-form" id="srForm" data-endpoint="{{ route('client.shipment-requests.store') }}"
                    enctype="multipart/form-data" novalidate>
                    <label class="srq-drop" id="srDrop">
                        <input type="file" name="file" id="srFile" accept=".pdf,application/pdf" required>
                        <span class="srq-drop__icon">@include('partials.identity-icon', ['name' => 'upload'])</span>
                        <strong class="srq-drop__title">Choose your PDF or drag it here</strong>
                        <span class="srq-drop__hint" id="srChosen">PDF only · up to 25 MB</span>
                        <span class="srq-drop__button" aria-hidden="true">Browse files</span>
                    </label>
                    <label class="srq-field"><span>Notes for our team (optional)</span>
                        <textarea name="client_notes" rows="3" maxlength="1000"
                            placeholder="e.g. Please deliver to our Laguna warehouse"></textarea>
                    </label>
                    <p class="cd-message" id="srStatus" role="status" hidden></p>
                    <div class="cd-progress" id="srProgress" role="progressbar" aria-label="Upload progress" aria-valuemin="0"
                        aria-valuemax="100" aria-valuenow="0" hidden><span id="srProgressBar"></span></div>
                    <div class="srq-submit"><button class="btn btn-primary" type="submit" id="srSubmit" disabled>Send request</button></div>
                </form>
            </section>

            <aside class="fcard srq-how" aria-labelledby="srqHowHeading">
                <h2 class="srq-title" id="srqHowHeading">How it works</h2>
                <ol class="srq-steps">
                    <li><span class="srq-steps__num" aria-hidden="true">1</span>
                        <div><strong>Upload</strong>
                            <p>Your B/L or AWB packet as one PDF (invoice and packing list included if you have them).</p>
                        </div>
                    </li>
                    <li><span class="srq-steps__num" aria-hidden="true">2</span>
                        <div><strong>Auto-read</strong>
                            <p>We read the documents automatically so our team can start faster.</p>
                        </div>
                    </li>
                    <li><span class="srq-steps__num" aria-hidden="true">3</span>
                        <div><strong>Confirm</strong>
                            <p>Our team checks the details and creates your shipment. You are notified.</p>
                        </div>
                    </li>
                </ol>
            </aside>
        </div>

        <section class="fcard srq-list" aria-labelledby="srqListHeading">
            <div class="srq-list__head">
                <h2 class="srq-title" id="srqListHeading">Your requests</h2><span class="srq-list__meta">Latest 50</span>
            </div>
            @if ($requests->isEmpty())
                <div class="qt-empty" role="status">
                    <span class="qt-empty__icon">@include('partials.identity-icon', ['name' => 'upload'])</span>
                    <strong>No requests yet</strong>
                    <span>Send your first shipping documents above. They will show up here with their status.</span>
                </div>
            @else
                <div class="table-wrap">
                    <table class="sr-table">
                        <thead>
                            <tr>
                                <th>Request</th>
                                <th>Sent</th>
                                <th>Documents</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $item)
                                @php($form = $item->extracted_json['form'] ?? [])
                                <tr>
                                    <td data-label="Request" class="srq-ref"><strong>{{ $item->referenceLabel() }}</strong>
                                        @if ($item->client_notes)
                                            <small>“{{ \Illuminate\Support\Str::limit($item->client_notes, 80) }}”</small>
                                        @endif
                                    </td>
                                    <td data-label="Sent" class="srq-nowrap">{{ $item->created_at?->format('M d, Y · g:i A') }}</td>
                                    <td data-label="Documents"><a href="{{ route('shipment-requests.file', $item->request_id) }}"
                                            target="_blank" rel="noopener">{{ $item->original_name }}</a>
                                        @if ($item->extraction_status === 'done')
                                            <small>Read: B/L {{ $form['bl_awb_no'] ?? '—' }} ·
                                                {{ ($form['port_of_loading'] ?? '—') . ' → ' . ($form['port_of_discharge'] ?? '—') }}</small>
                                        @elseif ($item->extraction_status === 'failed')
                                            <small>Automatic reading failed; our team will read it.</small>
                                        @endif
                                    </td>
                                    <td data-label="Status"><span
                                            class="sr-status sr-status-{{ $item->status }}">{{ ['pending' => 'Waiting for our team', 'converted' => 'Shipment created', 'declined' => 'Declined', 'cancelled' => 'Cancelled'][$item->status] ?? ucfirst($item->status) }}</span>
                                        @if ($item->status === 'declined' && $item->staff_note)
                                            <small>Reason: {{ $item->staff_note }}</small>
                                        @endif
                                    </td>
                                    <td data-label="Actions" class="sr-actions">
                                        @if ($item->status === 'converted' && $item->shipment)
                                            <a class="btn-sm srq-open" href="{{ route('client.shipments.show', $item->shipment_id) }}">Open {{ $item->shipment->reference_no }}</a>
                                        @endif
                                        @if ($item->status === 'pending')
                                            <form method="post" action="{{ route('client.shipment-requests.cancel', $item->request_id) }}"
                                                class="cd-inline-form" onsubmit="return confirm('Cancel this request?')">@csrf<button
                                                    type="submit" class="link cd-link-muted"
                                                    aria-label="Cancel request {{ $item->referenceLabel() }}">Cancel</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>

{{--
    FILE PURPOSE
    File   : resources/views/shipment-requests/index.blade.php
    Feature: Shipment requests
    Purpose: Staff page to review client shipment requests.
--}}

<x-app-layout title="{{ __('Shipment Requests') }}" active="shipment_requests" :breadcrumbs="[['Dashboard', route('dashboard')], ['Shipment Requests', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/client_documents.css') }}?v=22" rel="stylesheet">
        <link href="{{ asset('assets/css/queue_tiles.css') }}?v=2" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/client_documents.js') }}?v=5" defer></script>
    @endpush

    <div class="page sr-page">
        <header class="page-head qt-head">
            <div>
                <h1>{{ __('Shipment Requests') }}</h1>
                <p class="sub">{{ __('Clients send their shipping documents here. Confirm the auto-read draft to create the shipment.') }}</p>
            </div>
            <p class="qt-all">
                @if ($status === 'all')
                    <a href="{{ route('shipment-requests.index', ['status' => 'all']) }}" aria-current="page" class="is-active">{{ __('Showing all requests') }}</a>
                @else
                    <a class="btn" href="{{ route('shipment-requests.index', ['status' => 'all']) }}">{{ __('View all requests') }} @include('partials.identity-icon', ['name' => 'arrow'])</a>
                @endif
            </p>
        </header>
        @if (session('success'))
            <p class="flash" role="status">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <p class="flash flash-error" role="alert">{{ $errors->first() }}</p>
        @endif

        <nav class="qt-tiles" aria-label="{{ __('Filter requests by status') }}">
            @foreach ([
                'pending' => ['Pending', 'Waiting for a shipment to be created', 'warn', 'upload'],
                'converted' => ['Converted', 'Became shipments', 'ok', 'pass'],
                'declined' => ['Declined', 'Sent back to the client', 'bad', 'fail'],
                'cancelled' => ['Cancelled', 'Withdrawn by the client', 'neutral', 'back'],
            ] as $key => [$label, $note, $tone, $icon])
                <a class="qt-tile qt-tile--{{ $tone }} {{ $status === $key ? 'is-active' : '' }} {{ $key === 'pending' && ($counts[$key] ?? 0) > 0 ? 'has-work' : '' }}"
                    href="{{ route('shipment-requests.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif>
                    <span class="qt-tile__head"><span class="qt-tile__icon">@include('partials.identity-icon', ['name' => $icon])</span>{{ __((string) ($label)) }}</span>
                    <strong class="qt-tile__count">{{ number_format((int) ($counts[$key] ?? 0)) }}</strong>
                    <span class="qt-tile__note">{{ $note }}</span>
                </a>
            @endforeach
        </nav>

        <section class="fcard qt-queue" aria-labelledby="sr-queue-heading">
            <header class="qt-queue__head @if ($requests->isEmpty()) qt-sr @endif">
                <h2 id="sr-queue-heading">{{ ['pending' => 'Pending', 'converted' => 'Converted', 'declined' => 'Declined', 'cancelled' => 'Cancelled', 'all' => 'All requests'][$status] ?? __('Requests') }}</h2>
                <span class="qt-queue__count">{{ number_format($requests->total()) }} {{ $requests->total() === 1 ? 'request' : 'requests' }}</span>
            </header>
            @if ($requests->isEmpty())
                <div class="qt-empty" role="status">
                    <span class="qt-empty__icon">@include('partials.identity-icon', ['name' => $status === 'pending' ? 'pass' : 'upload'])</span>
                    <strong>{{ ['pending' => 'No requests waiting', 'converted' => 'No converted requests yet', 'declined' => 'No declined requests', 'cancelled' => 'No cancelled requests', 'all' => 'No requests yet'][$status] ?? __('No requests') }}</strong>
                    <span>{{ ['pending' => 'New shipping documents from clients will appear here for you to turn into shipments.', 'converted' => 'Requests turned into shipments will appear here.', 'declined' => 'Requests sent back to the client will appear here.', 'cancelled' => 'Requests the client withdrew will appear here.', 'all' => 'Clients send their shipping documents from Shipment Requests in their portal.'][$status] ?? '' }}</span>
                </div>
            @else
                <div class="table-wrap">
                    <table class="sr-table">
                        <thead>
                            <tr>
                                <th>{{ __('Request') }}</th>
                                <th>{{ __('Client') }}</th>
                                <th>{{ __('Documents') }}</th>
                                <th>{{ __('Auto-read') }}</th>
                                <th>{{ __('Status') }}</th>
                                @if ($requests->contains('status', 'pending'))
                                    <th>{{ __('Actions') }}</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($requests as $item)
                                @php($form = $item->extracted_json['form'] ?? [])
                                @php($checks = $item->extracted_json['checks'] ?? [])
                                <tr>
                                    <td data-label="{{ __('Request') }}">
                                        <strong>{{ $item->referenceLabel() }}</strong><small>{{ $item->created_at?->translatedFormat('M d, Y · g:i A') }}</small>
                                        @if ($item->client_notes)
                                            <small>“{{ \Illuminate\Support\Str::limit($item->client_notes, 120) }}”</small>
                                        @endif
                                    </td>
                                    <td data-label="{{ __('Client') }}">
                                        {{ $item->client?->client_name ?? '—' }}<small>{{ $item->submittedBy?->full_name }}</small></td>
                                    <td data-label="{{ __('Documents') }}"><a href="{{ route('shipment-requests.file', $item->request_id) }}"
                                            target="_blank" rel="noopener">{{ $item->original_name }}</a></td>
                                    <td data-label="{{ __('Auto-read') }}">
                                        @if ($item->extraction_status === 'done')
                                            B/L {{ $form['bl_awb_no'] ?? '—' }}<small>{{ ($form['port_of_loading'] ?? '—') . ' → ' . ($form['port_of_discharge'] ?? '—') }}
                                                · {{ count($form['containers'] ?? []) }} {{ __('container(s)') }}</small>
                                            @if ($checks)
                                                <small>{{ collect($checks)->where('ok', true)->count() }}/{{ count($checks) }}
                                                    {{ __('cross-checks passed') }}</small>
                                            @endif
                                        @elseif ($item->extraction_status === 'failed')
                                            <span class="cd-ai-warn">{{ __('Failed') }}</span><small>{{ $item->extraction_error }}</small>
                                        @else
                                            <small>{{ __('Not read yet') }}</small>
                                        @endif
                                        @if ($item->status === 'pending' && $item->extraction_status !== 'done')
                                            <button type="button" class="link"
                                                data-sr-extract="{{ route('shipment-requests.extract', $item->request_id) }}">{{ __('Run auto-read') }}</button>
                                        @endif
                                    </td>
                                    <td data-label="{{ __('Status') }}"><span
                                            class="sr-status sr-status-{{ $item->status }}">{{ ucfirst($item->status) }}</span>
                                        @if ($item->status === 'converted' && $item->shipment)
                                            <small><a
                                                    href="{{ route('shipments.show', $item->shipment_id) }}">{{ $item->shipment->reference_no }}</a></small>
                                        @endif
                                        @if ($item->status === 'declined')
                                            <small>{{ $item->staff_note }}</small>
                                        @endif
                                        @if ($item->reviewedBy)
                                            <small>{{ __('by') }} {{ $item->reviewedBy->full_name }}</small>
                                        @endif
                                    </td>
                                    @if ($requests->contains('status', 'pending'))
                                    <td data-label="{{ __('Actions') }}" class="sr-actions">
                                        @if ($item->status === 'pending')
                                            <div class="sr-action-group">
                                            <a class="btn btn-primary sr-action-btn"
                                                href="{{ route('shipments.add', ['request' => $item->request_id]) }}">{{ __('Create shipment') }}</a>
                                            <details class="cd-reject">
                                                <summary class="sr-action-btn sr-decline-btn">{{ __('Decline') }}</summary>
                                                <form method="post" action="{{ route('shipment-requests.decline', $item->request_id) }}">
                                                    @csrf<label>{{ __('Reason for the client') }}<input name="staff_note" maxlength="255" required
                                                            placeholder="{{ __('e.g. Please send the complete B/L') }}"></label><button type="submit"
                                                        class="btn btn-primary">{{ __('Decline and notify') }}</button></form>
                                            </details>
                                            </div>
                                        @endif
                                    </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($requests->hasPages())
                    <footer class="bill-table-foot"><span>{{ __('Page') }} {{ $requests->currentPage() }} {{ __('of') }} {{ $requests->lastPage() }}</span>
                        <nav class="bill-pager">
                            @if ($requests->previousPageUrl())
                                <a href="{{ $requests->previousPageUrl() }}">{{ __('Previous') }}</a>
                                @endif @if ($requests->nextPageUrl())
                                    <a href="{{ $requests->nextPageUrl() }}">{{ __('Next') }}</a>
                                @endif
                        </nav>
                    </footer>
                @endif
            @endif
        </section>
    </div>
</x-app-layout>

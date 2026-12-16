{{--
    FILE PURPOSE
    File   : resources/views/shipments/delivery_receipt.blade.php
    Feature: Delivery confirmation
    Purpose: Printable delivery receipt (A4 or phone screen): shipment, cargo, truck and driver, who
             received it with their signature, and the client's confirmation and rating.
--}}
@php
    $podEvent = $delivery->events->where('type', 'delivered')->last();
    $receiptNo = 'DR-'.$shipment->reference_no;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $receiptNo }} | {{ __('Delivery receipt') }}</title>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/delivery_receipt.css') }}?v=2" rel="stylesheet">
</head>
<body>
    <div class="bar no-print">
        <button type="button" class="btn" onclick="history.length > 1 ? history.back() : window.close()">{{ __('Back') }}</button>
        <button type="button" class="btn btn-primary" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
    </div>

    <main class="sheet">
        <header class="head">
            <div>
                <p class="brand">Astra Cargo Impex Solutions OPC</p>
                <h1>{{ __('Delivery receipt') }}</h1>
            </div>
            <dl class="meta">
                <dt>{{ __('Receipt no.') }}</dt><dd>{{ $receiptNo }}</dd>
                <dt>{{ __('Delivered') }}</dt><dd>{{ $delivery->delivered_at?->translatedFormat('M d, Y · g:i A') ?? '—' }}</dd>
            </dl>
        </header>

        <section class="grid">
            <div>
                <h2>{{ __('Delivered to') }}</h2>
                <p class="strong">{{ $shipment->client?->client_name ?? $shipment->consignee_name ?? '—' }}</p>
                <p>{{ $delivery->delivery_address ?: '—' }}</p>
                @if ($delivery->receiving_contact)<p class="muted">{{ $delivery->receiving_contact }}</p>@endif
            </div>
            <div>
                <h2>{{ __('Shipment') }}</h2>
                <dl class="kv">
                    <dt>{{ __('Reference') }}</dt><dd>{{ $shipment->reference_no }}</dd>
                    <dt>{{ __('BL / AWB No.') }}</dt><dd>{{ $shipment->bl_awb_no ?: '—' }}</dd>
                    <dt>{{ __('Packages') }}</dt><dd>{{ $shipment->total_packages ?? '—' }}</dd>
                    <dt>{{ __('Gross weight') }}</dt><dd>{{ $shipment->total_gross_weight !== null ? number_format((float) $shipment->total_gross_weight, 2).' kg' : '—' }}</dd>
                </dl>
            </div>
        </section>

        <section>
            <h2>{{ __('Containers') }}</h2>
            <table>
                <thead><tr><th>{{ __('Container No.') }}</th><th>{{ __('Size / Type') }}</th><th>{{ __('Seal No.') }}</th></tr></thead>
                <tbody>
                    @forelse ($shipment->containers as $container)
                        <tr><td>{{ $container->container_no }}</td><td>{{ $container->size_type ?: '—' }}</td><td>{{ $container->seal_no ?: '—' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="muted">{{ __('No containers recorded.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="grid">
            <div>
                <h2>{{ __('Truck') }}</h2>
                <dl class="kv">
                    <dt>{{ __('Driver') }}</dt><dd>{{ $delivery->driver?->full_name ?? $delivery->driver_name ?? '—' }}</dd>
                    <dt>{{ __('Trucking') }}</dt><dd>{{ $delivery->trucker ?: '—' }}</dd>
                    <dt>{{ __('Plate No.') }}</dt><dd>{{ $delivery->plate_no ?: '—' }}</dd>
                </dl>
            </div>
            <div>
                <h2>{{ __('Received') }}</h2>
                <dl class="kv">
                    <dt>{{ __('Received by') }}</dt><dd>{{ $delivery->received_by ?: '—' }}</dd>
                    <dt>{{ __('Location') }}</dt><dd>{{ $delivery->pod_lat !== null ? number_format((float) $delivery->pod_lat, 5).', '.number_format((float) $delivery->pod_lng, 5) : __('Not shared') }}</dd>
                    @if ($delivery->pod_remarks)<dt>{{ __('Remarks') }}</dt><dd>{{ $delivery->pod_remarks }}</dd>@endif
                </dl>
            </div>
        </section>

        <section class="sign">
            <div>
                <h2>{{ __('Receiver signature') }}</h2>
                @if ($delivery->pod_signature_path)
                    <img src="{{ route('delivery.proof.signature', $delivery->delivery_id) }}" alt="{{ __('Receiver signature') }}">
                @else
                    <div class="blank"></div>
                @endif
                <p class="line">{{ $delivery->received_by }}</p>
            </div>
            <div>
                <h2>{{ __('Client confirmation') }}</h2>
                @if ($delivery->client_confirmed_at)
                    <p class="strong {{ $delivery->client_has_issue ? 'warn' : 'ok' }}">
                        {{ $delivery->client_has_issue ? __('Received with a problem reported') : __('Received in good condition') }}</p>
                    <p class="muted">{{ $delivery->client_confirmed_at->translatedFormat('M d, Y · g:i A') }}</p>
                    @if ($delivery->client_rating)
                        <p class="stars" aria-label="{{ __(':n out of 5 stars', ['n' => $delivery->client_rating]) }}">{{ str_repeat('★', $delivery->client_rating) }}<span>{{ str_repeat('★', 5 - $delivery->client_rating) }}</span></p>
                    @endif
                    @if ($delivery->client_feedback)<p>“{{ $delivery->client_feedback }}”</p>@endif
                @else
                    <p class="muted">{{ __('Not confirmed by the client yet.') }}</p>
                @endif
            </div>
        </section>

        @if ($podEvent && $podEvent->photos)
            <section class="no-print-small">
                <h2>{{ __('Delivery photos') }}</h2>
                <div class="photos">
                    @foreach ($podEvent->photos as $i => $path)
                        <img src="{{ route('delivery.proof.photo', [$podEvent->event_id, $i]) }}" alt="{{ __('Delivery photo :n', ['n' => $i + 1]) }}">
                    @endforeach
                </div>
            </section>
        @endif

        <footer class="foot">{{ __('Generated by AstraTrack on :date.', ['date' => now()->translatedFormat('M d, Y · g:i A')]) }}</footer>
    </main>
</body>
</html>

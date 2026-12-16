{{--
    FILE PURPOSE
    File   : resources/views/shipments/_delivery_proof.blade.php
    Feature: Driver role
    Purpose: Inside the Delivery tab: what the assigned driver recorded (trip started, arrived, failed
             attempts, delivered) and the proof of delivery (receiver, photos, signature, GPS).
             Shown to admin and staff on the shipment page, and to the client on their shipment page.
--}}
@php
    $delivery->loadMissing(['events.user', 'driver']);
    $stepLabels = ['started' => 'Trip started', 'arrived' => 'Arrived at drop-off', 'delivered' => 'Delivered', 'failed' => 'Delivery attempt failed', 'delayed' => 'Running late', 'rescheduled' => 'New attempt planned by the office'];
    $podEvent = $delivery->events->where('type', 'delivered')->last();
@endphp
@if ($delivery->events->isNotEmpty() || $delivery->received_by)
    <div class="pod-block">
        @if ($delivery->received_by)
            <h3 class="pod-title">{{ __('Proof of delivery') }}</h3>
            <div class="field-row">
                <div class="dfield"><div class="lbl">{{ __('Received by') }}</div><div class="val">{{ $delivery->received_by }}</div></div>
                <div class="dfield"><div class="lbl">{{ __('Delivered at') }}</div><div class="val">{{ $delivery->delivered_at?->translatedFormat('M d, Y · g:i A') ?? '—' }}</div></div>
                <div class="dfield"><div class="lbl">{{ __('Location') }}</div><div class="val">
                    @if ($delivery->pod_lat !== null)
                        <a href="https://www.google.com/maps?q={{ $delivery->pod_lat }},{{ $delivery->pod_lng }}" target="_blank" rel="noopener" title="{{ number_format((float) $delivery->pod_lat, 5) }}, {{ number_format((float) $delivery->pod_lng, 5) }}">{{ __("Open where it was signed") }} ↗</a>
                    @else
                        {{ __('Not shared') }}
                    @endif
                </div></div>
            </div>
            @if ($delivery->pod_remarks)
                <div class="dfield"><div class="lbl">{{ __('Driver remarks') }}</div><div class="val">{{ $delivery->pod_remarks }}</div></div>
            @endif
            <div class="pod-media" aria-label="{{ __('Photo and signature') }}">
                @foreach ($podEvent?->photos ?? [] as $i => $path)
                    <a class="pod-photo" href="{{ route('delivery.proof.photo', [$podEvent->event_id, $i]) }}" target="_blank" rel="noopener">
                        <img src="{{ route('delivery.proof.photo', [$podEvent->event_id, $i]) }}" alt="{{ __('Delivery photo :n', ['n' => $i + 1]) }}" loading="lazy"></a>
                @endforeach
                @if ($delivery->pod_signature_path)
                    <a class="pod-sign" href="{{ route('delivery.proof.signature', $delivery->delivery_id) }}" target="_blank" rel="noopener">
                        <img src="{{ route('delivery.proof.signature', $delivery->delivery_id) }}" alt="{{ __('Receiver signature') }}" loading="lazy"></a>
                @endif
            </div>
        @endif

        @if ($delivery->events->isNotEmpty())
            <h3 class="pod-title">{{ __('Driver updates') }}</h3>
            <ol class="pod-steps">
                @foreach ($delivery->events as $event)
                    <li class="pod-step pod-{{ $event->type }}">
                        <strong>{{ __($stepLabels[$event->type] ?? $event->type) }}</strong>
                        <span>{{ $event->created_at->translatedFormat('M d, Y · g:i A') }}{{ $event->user ? ' · '.$event->user->full_name : '' }}</span>
                        @if ($event->type === 'delayed')
                            <span class="pod-reason">{{ __((string) $event->reasonLabel()) }}{{ $event->note ? ': '.$event->note : '' }}</span>
                        @endif
                        @if ($event->type === 'failed')
                            <span class="pod-reason">{{ __((string) $event->reasonLabel()) }}{{ $event->note ? ': '.$event->note : '' }}</span>
                            @if ($event->photos)
                                <span class="pod-media">
                                    @foreach ($event->photos as $i => $path)
                                        <a class="pod-photo" href="{{ route('delivery.proof.photo', [$event->event_id, $i]) }}" target="_blank" rel="noopener">
                                            <img src="{{ route('delivery.proof.photo', [$event->event_id, $i]) }}" alt="{{ __('Photo :n', ['n' => $i + 1]) }}" loading="lazy"></a>
                                    @endforeach
                                </span>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
@endif

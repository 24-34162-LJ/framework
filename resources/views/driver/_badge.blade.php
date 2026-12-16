{{-- Delivery status badge for the driver pages. Needs $delivery. --}}
@php
    [$class, $label] = match ($delivery->status) {
        'in_transit' => ['b-route', $delivery->arrived_at ? 'Arrived' : 'On the way'],
        'delivered' => ['b-done', 'Delivered'],
        'cancelled' => ['b-fail', 'Cancelled'],
        default => ['b-next', 'Scheduled'],
    };
@endphp
<span class="badge {{ $class }}">{{ __($label) }}</span>

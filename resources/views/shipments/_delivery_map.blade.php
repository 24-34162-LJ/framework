{{--
    FILE PURPOSE
    File   : resources/views/shipments/_delivery_map.blade.php
    Feature: Delivery map
    Purpose: Delivery map: Google's map (keyless embed) with Google's route to the drop-off, starting at
             the driver's phone or the truck's last reported position. $mode 'driver' uses the driver's own GPS
             and reports it to the office; 'viewer' (office and client) follows the truck's last position.
--}}
@php
    app(\App\Services\DeliveryGeocoder::class)->locate($delivery);
    $mapMode = $mode ?? 'viewer';
    $mapData = \App\Http\Controllers\DeliveryMapController::payload($delivery);
    $steps = ['scheduled' => __('Scheduled'), 'in_transit' => __('On the way'), 'arrived' => __('Arrived'), 'delivered' => __('Delivered')];
    $stepKeys = array_keys($steps);
    // Arriving keeps the status "in_transit" and records arrived_at, so show it as its own step.
    $stepNow = $delivery->status === 'in_transit' && $delivery->arrived_at ? 'arrived' : $delivery->status;
    $current = array_search($stepNow, $stepKeys, true);
@endphp
@once
    <link rel="stylesheet" href="{{ asset('assets/css/delivery_map.css') }}?v=4">
    <script src="{{ asset('assets/js/delivery_map.js') }}?v=8" defer></script>
@endonce
@if ($delivery->delivery_address)
    <div class="dmap" data-delivery-map
        data-mode="{{ $mapMode }}"
        data-address="{{ $delivery->delivery_address }}"
        data-state="{{ json_encode($mapData) }}"
        data-feed-url="{{ route('delivery.map', $delivery->delivery_id, false) }}"
        @if ($mapMode === 'driver') data-position-url="{{ route('driver.position', $delivery->delivery_id, false) }}" @endif
        data-t-updated="{{ __('Truck location updated :time') }}"
        data-t-no-gps="{{ __('Turn on location to share where the truck is.') }}"
        data-t-live="{{ __('Live location on · keep this page open') }}"
        data-t-sharing="{{ __('Sharing your location with the office while on the way.') }}"
    data-t-signed-out="{{ __('You were signed out, so your location is no longer shared. Sign in again.') }}">
        <div class="dmap-canvas" role="img" aria-label="{{ __('Map of the delivery route') }}"></div>
        <p class="dmap-note" data-map-note aria-live="polite">
            @if ($delivery->eta_at && $delivery->status === 'in_transit' && ! $delivery->arrived_at)
                {{ __('Running late. New arrival time: about :time', ['time' => $delivery->eta_at->format('g:i A')]) }}
            @endif
            @unless ($mapData['dest'])
                {{ __('This address could not be found on the map.') }}
            @endunless
            @if ($mapMode === 'viewer' && $delivery->status === 'in_transit' && empty($mapData['truck']))
                {{-- Clients never see the office's setup advice --}}
                {{ ($audience ?? 'office') === 'client'
                    ? __('The truck\'s live location will show here once the driver shares it.')
                    : ($delivery->driver_user_id
                        ? __('Waiting for the driver\'s phone to share the truck\'s location.')
                        : __('No live truck location: this driver is not using the driver app. Pick a driver account in Edit to see the route.')) }}
            @endif
        </p>
        @if ($mapMode === 'viewer' && $current !== false)
            <ol class="dmap-steps" aria-label="{{ __('Delivery status') }}">
                @foreach ($steps as $key => $label)
                    @php($index = array_search($key, $stepKeys, true))
                    <li class="{{ $index < $current ? 'is-done' : ($index === $current ? 'is-now' : '') }}" @if ($index === $current) aria-current="step" @endif>
                        <span class="dot" aria-hidden="true"></span>{{ $label }}
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
@endif

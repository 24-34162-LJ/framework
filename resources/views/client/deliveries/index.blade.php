{{--
    FILE PURPOSE
    File   : resources/views/client/deliveries/index.blade.php
    Feature: Client portal - My Deliveries
    Purpose: Shopee-style delivery tabs (To pay, Scheduled, On the way, To confirm, Completed, Problems).
             Each card opens its shipment and shows one date bar; To confirm cards link to the
             existing confirm-and-rate form; Completed cards show the client's stars.
--}}

<x-app-layout title="{{ __('My Deliveries') }}" active="deliveries" :breadcrumbs="[['Dashboard', route('client.dashboard')], ['My Deliveries', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        {{-- page frame (breadcrumb bar, page head, tabs) lives in shipments.css for every standard-layout page --}}
        <link href="{{ asset('assets/css/shipments.css') }}?v=14" rel="stylesheet">
        <link href="{{ asset('assets/css/delivery_confirmation.css') }}?v=2" rel="stylesheet">
        <link href="{{ asset('assets/css/client_deliveries.css') }}?v=6" rel="stylesheet">
    @endpush

    <div class="page client-deliveries-page">
        <header class="page-head">
            <div>
                <h1>{{ __('My Deliveries') }}</h1>
                <p class="sub">{{ __('Follow every delivery from scheduling to your door.') }}</p>
            </div>
        </header>

        @if (session('success'))
            <p class="flash" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="flash flash-error" role="alert">{{ session('error') }}</p>
        @endif

        <nav class="tabs dl-tabs" aria-label="{{ __('Delivery lists') }}">
            @foreach ($tabs as $key => $label)
                <a class="tab {{ $tab === $key ? 'active' : '' }}" href="{{ route('client.deliveries', ['tab' => $key]) }}"
                    @if ($tab === $key) aria-current="page" @endif>
                    {{ __($label) }}
                    <span class="tab-count{{ $counts[$key] ? '' : ' is-zero' }}">{{ $counts[$key] }}</span>
                </a>
            @endforeach
        </nav>

        @if ($items->isEmpty())
            <section class="fcard dl-empty">
                <p><strong>{{ [
                    'to_pay' => __('No bills to pay.'),
                    'scheduled' => __('No deliveries scheduled.'),
                    'on_the_way' => __('Nothing on the way right now.'),
                    'to_confirm' => __('Nothing waiting for your confirmation.'),
                    'completed' => __('No completed deliveries yet.'),
                    'problems' => __('No delivery problems.'),
                ][$tab] }}</strong></p>
                <a class="link" href="{{ route('client.shipments') }}">{{ __('See all my shipments') }}</a>
            </section>
        @else
            <ul class="dl-list">
                @foreach ($items as $item)
                    <li class="fcard dl-card">
                        @if ($item['kind'] === 'bill')
                            <a class="dl-main" href="{{ route('client.billing') }}">
                                <span class="dl-top">
                                    <strong class="dl-ref">{{ $item['title'] }}</strong>
                                    <span class="dl-state">{{ $item['part_paid'] ? __('Part paid') : __('Unpaid') }}</span>
                                </span>
                                @if ($item['reference'])<span class="dl-sub">{{ __('Shipment :ref', ['ref' => $item['reference']]) }}</span>@endif
                                <span class="dl-total">{{ __('Total') }}: <strong>₱{{ number_format($item['amount'], 2) }}</strong></span>
                                <span class="dl-bar is-{{ $item['tone'] }}">{{ $item['bar'] }}</span>
                            </a>
                        @else
                            <div class="dl-head">
                            {{-- proof-of-delivery photo from the driver (like a product picture); a truck tile until there is one --}}
                            @if ($item['photo'])
                                <a class="dl-thumb" href="{{ $item['photo']['url'] }}" target="_blank" rel="noopener">
                                    <img src="{{ $item['photo']['url'] }}" alt="{{ __('Proof of delivery photo for :ref', ['ref' => $item['title']]) }}" width="80" height="80" loading="lazy" decoding="async">
                                    @if ($item['photo']['more'] > 0)<span class="dl-more">+{{ $item['photo']['more'] }}</span>@endif
                                </a>
                            @else
                                <span class="dl-thumb is-empty" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg></span>
                            @endif
                            <a class="dl-main" href="{{ route('client.shipments.show', $item['shipment_id']) }}">
                                <span class="dl-top">
                                    <strong class="dl-ref">{{ $item['title'] }}</strong>
                                    <span class="dl-state">{{ __(['scheduled' => 'Scheduled', 'in_transit' => 'On the way', 'arrived' => 'Arrived', 'delivered' => 'Delivered', 'failed' => 'Failed', 'cancelled' => 'Cancelled'][$item['status']] ?? ucfirst($item['status'])) }}</span>
                                </span>
                                @if ($item['address'])<span class="dl-sub">{{ $item['address'] }}</span>@endif
                                <span class="dl-bar is-{{ $item['tone'] }}">{{ $item['bar'] }}</span>
                            </a>
                            </div>
                            @if ($item['pod'])
                                {{-- the driver's proof, on the card, so it can be checked before confirming --}}
                                <section class="dl-pod" aria-label="{{ __('Proof of delivery') }}">
                                    <h3 class="dl-pod-title">{{ __('Proof of delivery') }}</h3>
                                    <dl class="dl-pod-facts">
                                        @if ($item['pod']['received_by'])
                                            <div><dt>{{ __('Received by') }}</dt><dd>{{ $item['pod']['received_by'] }}</dd></div>
                                        @endif
                                        @if ($item['pod']['at'])
                                            <div><dt>{{ __('Delivered at') }}</dt><dd>{{ $item['pod']['at'] }}</dd></div>
                                        @endif
                                        @if ($item['pod']['remarks'])
                                            <div class="dl-pod-wide"><dt>{{ __('Driver remarks') }}</dt><dd>{{ $item['pod']['remarks'] }}</dd></div>
                                        @endif
                                    </dl>
                                    @if ($item['pod']['photos'] || $item['pod']['signature'])
                                        <div class="dl-pod-media">
                                            @foreach ($item['pod']['photos'] as $i => $url)
                                                <a class="dl-pod-photo" href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="{{ __('Delivery photo :n', ['n' => $i + 1]) }}" width="96" height="96" loading="lazy" decoding="async"></a>
                                            @endforeach
                                            @if ($item['pod']['signature'])
                                                <a class="dl-pod-photo dl-pod-sign" href="{{ $item['pod']['signature'] }}" target="_blank" rel="noopener"><img src="{{ $item['pod']['signature'] }}" alt="{{ __('Receiver signature') }}" width="144" height="96" loading="lazy" decoding="async"></a>
                                            @endif
                                        </div>
                                    @endif
                                </section>
                            @endif
                            @if ($item['can_rate'])
                                {{-- Confirm & rate right here; the same rating counts toward the shipment's rating --}}
                                @php($fid = 'dl' . $item['delivery_id'])
                                <form class="dl-actions dl-rate-form dconfirm-form" method="POST" action="{{ route('delivery.confirm', $item['delivery_id']) }}">
                                    @csrf
                                    <input type="hidden" name="return" value="deliveries">
                                    <fieldset class="dl-outcome">
                                        <legend>{{ __('Did everything arrive in good condition?') }}</legend>
                                        <label class="dconfirm-choice"><input type="radio" name="outcome" value="good" checked required> {{ __('Yes, received in good condition') }}</label>
                                        <label class="dconfirm-choice"><input type="radio" name="outcome" value="issue" data-needs-comment="{{ $fid }}c"> {{ __('No, there is a problem') }}</label>
                                    </fieldset>
                                    <fieldset>
                                        <legend>{{ __('Rate the delivery') }}</legend>
                                        <div class="dconfirm-rate">
                                            @for ($star = 5; $star >= 1; $star--)
                                                <input type="radio" id="{{ $fid }}r{{ $star }}" name="rating" value="{{ $star }}" @checked($star === 5) required>
                                                <label for="{{ $fid }}r{{ $star }}" title="{{ __(':n out of 5 stars', ['n' => $star]) }}"><span class="sr-only">{{ __(':n out of 5 stars', ['n' => $star]) }}</span>★</label>
                                            @endfor
                                        </div>
                                    </fieldset>
                                    <label class="dconfirm-label" for="{{ $fid }}c">{{ __('Comments (required if there is a problem)') }}</label>
                                    <textarea id="{{ $fid }}c" name="feedback" rows="2" maxlength="500"></textarea>
                                    <div class="dl-rate-foot">
                                        <a class="link" href="{{ route('client.shipments.show', $item['shipment_id']) }}#deliveryConfirm">{{ __('Full delivery details') }}</a>
                                        <button type="submit" class="btn btn-primary">{{ __('Confirm & rate') }}</button>
                                    </div>
                                </form>
                            @elseif ($item['rating'])
                                <div class="dl-actions dl-rated">
                                    <span class="dl-stars" role="img" aria-label="{{ __(':n out of 5 stars', ['n' => $item['rating']]) }}">
                                        @for ($star = 1; $star <= 5; $star++)<span class="{{ $star <= $item['rating'] ? 'on' : '' }}" aria-hidden="true">★</span>@endfor
                                    </span>
                                    @if ($item['issue'])<span class="dl-issue">{{ __('Reported a problem') }}</span>@endif
                                    @if ($item['shipment_rating'])
                                        <span class="dl-ship-rating">{{ __('Shipment rating :avg of 5 · :n trips', ['avg' => $item['shipment_rating']['avg'], 'n' => $item['shipment_rating']['count']]) }}</span>
                                    @endif
                                </div>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-app-layout>

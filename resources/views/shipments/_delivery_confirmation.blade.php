{{--
    FILE PURPOSE
    File   : resources/views/shipments/_delivery_confirmation.blade.php
    Feature: Delivery confirmation
    Purpose: Inside the Delivery tab once a shipment is delivered: the receipt link, and the client's
             confirmation and rating. The client sees a short form until they confirm; the office
             sees the answer.
--}}
@if ($delivery->status === 'delivered')
    @php($isClient = auth()->user()?->role === 'client')
    <div class="dconfirm" id="deliveryConfirm">
        <div class="dconfirm-head">
            <h3 class="pod-title">{{ __('Delivery confirmation') }}</h3>
            <a class="btn btn-secondary btn-sm" href="{{ route('delivery.receipt', $delivery->delivery_id) }}" target="_blank" rel="noopener">{{ __('Delivery receipt') }}</a>
        </div>

        @if ($delivery->client_confirmed_at)
            <p class="dconfirm-result {{ $delivery->client_has_issue ? 'is-issue' : 'is-good' }}">
                {{ $delivery->client_has_issue ? __('Received with a problem reported') : __('Received in good condition') }}
                <span>· {{ $delivery->client_confirmed_at->translatedFormat('M d, Y · g:i A') }}</span>
            </p>
            <p class="dconfirm-stars" aria-label="{{ __(':n out of 5 stars', ['n' => $delivery->client_rating]) }}">{{ str_repeat('★', (int) $delivery->client_rating) }}<span aria-hidden="true">{{ str_repeat('★', 5 - (int) $delivery->client_rating) }}</span></p>
            @if ($delivery->client_feedback)
                <p class="dconfirm-feedback">“{{ $delivery->client_feedback }}”</p>
            @endif
            {{-- the trip's stars count toward the whole shipment: show the shipment's average when it has several trips --}}
            @php($shipRating = app(\App\Services\ClientDeliveries::class)->shipmentRatings([(int) $delivery->shipment_id])[(int) $delivery->shipment_id] ?? null)
            @if ($shipRating && $shipRating['count'] > 1)
                <p class="dconfirm-ship-rating">{{ __('Shipment rating :avg of 5 · :n trips', ['avg' => $shipRating['avg'], 'n' => $shipRating['count']]) }}</p>
            @endif
        @elseif ($isClient)
            <form method="POST" action="{{ route('delivery.confirm', $delivery->delivery_id) }}" class="dconfirm-form">
                @csrf
                <fieldset>
                    <legend>{{ __('Did everything arrive in good condition?') }}</legend>
                    <label class="dconfirm-choice"><input type="radio" name="outcome" value="good" @checked(old('outcome', 'good') === 'good') required> {{ __('Yes, received in good condition') }}</label>
                    <label class="dconfirm-choice"><input type="radio" name="outcome" value="issue" @checked(old('outcome') === 'issue')> {{ __('No, there is a problem') }}</label>
                    @error('outcome')<span class="field-error">{{ $message }}</span>@enderror
                </fieldset>
                <fieldset>
                    <legend>{{ __('Rate the delivery') }}</legend>
                    <div class="dconfirm-rate">
                        @for ($star = 5; $star >= 1; $star--)
                            <input type="radio" id="rate{{ $star }}" name="rating" value="{{ $star }}" @checked((int) old('rating', 5) === $star) required>
                            <label for="rate{{ $star }}" title="{{ __(':n out of 5 stars', ['n' => $star]) }}"><span class="sr-only">{{ __(':n out of 5 stars', ['n' => $star]) }}</span>★</label>
                        @endfor
                    </div>
                    @error('rating')<span class="field-error">{{ $message }}</span>@enderror
                </fieldset>
                <label class="dconfirm-label" for="confirmFeedback">{{ __('Comments (required if there is a problem)') }}</label>
                <textarea id="confirmFeedback" name="feedback" rows="3" maxlength="500">{{ old('feedback') }}</textarea>
                @error('feedback')<span class="field-error">{{ $message }}</span>@enderror
                <button type="submit" class="btn btn-primary">{{ __('Confirm delivery') }}</button>
            </form>
        @else
            <p class="dconfirm-wait">{{ __('Waiting for the client to confirm they received it.') }}</p>
        @endif
    </div>
    @once
        <link rel="stylesheet" href="{{ asset('assets/css/delivery_confirmation.css') }}?v=2">
    @endonce
@endif

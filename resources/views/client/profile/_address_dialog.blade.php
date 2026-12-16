{{--
    FILE PURPOSE
    File   : resources/views/client/profile/_address_dialog.blade.php
    Feature: Client delivery addresses
    Purpose: Add / edit a delivery address: the address in words and a pin on the map (required).
             Used on My Profile and, with $required = true, as the popup a client sees on every page
             until they save their first delivery address (it cannot be closed then).
--}}
@php
    $required = $required ?? false;
    $addressErrors = $errors->getBag('address');
    $reopen = $addressErrors->any() && old('_address_form') === ($required ? 'required' : 'profile');
@endphp
<link href="{{ asset('assets/css/address_picker.css') }}?v=4" rel="stylesheet">
<script src="{{ asset('assets/js/address_picker.js') }}?v=3" defer></script>
<dialog class="addr-dialog" data-address-dialog @if ($required) data-required @endif @if ($required || $reopen) data-auto-open @endif
    aria-labelledby="addrTitle{{ $required ? 'Req' : '' }}">
    <form method="post" action="{{ route('client.addresses.save') }}" novalidate data-address-form>
        @csrf
        <input type="hidden" name="_address_form" value="{{ $required ? 'required' : 'profile' }}">
        <input type="hidden" name="address_id" value="{{ $reopen ? old('address_id') : '' }}">
        <header class="addr-head">
            <div>
                <h2 id="addrTitle{{ $required ? 'Req' : '' }}" data-address-title>{{ $required ? __('Where should we deliver your cargo?') : __('Delivery address') }}</h2>
                <p>{{ $required
                    ? __('Add the address where you receive shipments and pin the exact spot, like your warehouse gate. Our drivers navigate to this pin. You can add more addresses later in My Profile.')
                    : __('Pin the exact spot where the truck should stop. Our drivers navigate to this pin.') }}</p>
            </div>
            @unless ($required)
                <button type="button" class="addr-close" data-address-close aria-label="{{ __('Close') }}">&times;</button>
            @endunless
        </header>

        <div class="addr-body">
            @if ($reopen)
                <div class="addr-error" role="alert">{{ $addressErrors->first() }}</div>
            @endif
            <div class="addr-grid">
                <label class="addr-wide"><span>{{ __('Name of this place') }} <span class="req">*</span></span>
                    <input name="label" maxlength="60" required value="{{ $reopen ? old('label') : ($required ? __('Main warehouse') : '') }}" placeholder="{{ __('e.g. Main warehouse, Calamba plant') }}"></label>
                <label>{{ __('House / Unit / Lot No.') }}<input name="house_no" maxlength="50" value="{{ $reopen ? old('house_no') : '' }}" placeholder="{{ __('e.g. Lot 12') }}"></label>
                <label>{{ __('Street') }}<input name="street" maxlength="100" value="{{ $reopen ? old('street') : '' }}" placeholder="{{ __('e.g. Industrial Ave.') }}"></label>
                <label class="addr-wide"><span>{{ __('Barangay, Town, Province') }} <span class="req">*</span></span>
                    <input name="place" maxlength="150" required value="{{ $reopen ? old('place') : '' }}" placeholder="{{ __('e.g. Brgy. Santol, Mataasnakahoy, Batangas') }}" autocomplete="off"></label>
            </div>

            <div class="addr-map-head">
                <strong>{{ __('Pin the delivery spot') }} <span class="req">*</span></strong>
                <div class="addr-map-tools">
                    <button type="button" class="btn btn-secondary btn-sm" data-map-find>{{ __('Find address on map') }}</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-map-here>{{ __('Use my current location') }}</button>
                </div>
            </div>
            <div class="pin-map" data-pin-map tabindex="0" aria-label="{{ __('Map. Click or tap to place the pin; drag to move the map.') }}">
                <div class="pin-map-tiles" data-tiles></div>
                <div class="pin-map-pin" data-pin hidden aria-hidden="true"></div>
                <div class="pin-map-zoom">
                    <button type="button" data-zoom="1" aria-label="{{ __('Zoom in') }}">+</button>
                    <button type="button" data-zoom="-1" aria-label="{{ __('Zoom out') }}">&minus;</button>
                </div>
                <p class="pin-map-credit">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a></p>
            </div>
            <p class="addr-map-coords" data-map-coords></p>
            <p class="addr-map-note" data-map-note aria-live="polite">{{ __('Click or tap the map to drop the pin. Zoom in to place it on the gate or loading bay.') }}</p>
            <input type="hidden" name="lat" value="{{ $reopen ? old('lat') : '' }}" data-lat>
            <input type="hidden" name="lng" value="{{ $reopen ? old('lng') : '' }}" data-lng>

            <div class="addr-grid">
                <label class="addr-wide">{{ __('Landmark or directions · Optional') }}<input name="landmark" maxlength="200" value="{{ $reopen ? old('landmark') : '' }}" placeholder="{{ __('e.g. Blue gate beside the Petron station') }}"></label>
                <label>{{ __('Receiver name · Optional') }}<input name="contact_name" maxlength="100" value="{{ $reopen ? old('contact_name') : '' }}" placeholder="{{ __('Who receives the cargo') }}"></label>
                <label>{{ __('Receiver mobile · Optional') }}<input name="contact_phone" type="tel" maxlength="20" value="{{ $reopen ? old('contact_phone') : '' }}" placeholder="{{ __('e.g. 0917 123 4567') }}"></label>
                @unless ($required)
                    <label class="addr-check addr-wide"><input type="checkbox" name="is_default" value="1" @checked($reopen && old('is_default'))> {{ __('Use as my default delivery address') }}</label>
                @endunless
            </div>
        </div>

        <footer class="addr-foot">
            @if ($required)
                <span class="addr-foot-note">{{ __('Required before you continue.') }}</span>
            @else
                <button type="button" class="btn btn-secondary" data-address-close>{{ __('Cancel') }}</button>
            @endif
            <button type="submit" class="btn btn-primary">{{ __('Save address') }}</button>
        </footer>
    </form>
</dialog>

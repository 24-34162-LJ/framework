{{--
    FILE PURPOSE
    File   : resources/views/driver/proof.blade.php
    Feature: Driver role
    Purpose: Proof of delivery: photos of the cargo, receiver's name and signature, remarks, GPS.
             Saving marks the delivery (and the shipment, when allowed) as Delivered.
--}}
<x-driver-layout :title="__('Proof of delivery')">
    <x-slot:header>
        <header class="appbar">
            <a class="icon-btn" href="{{ route('driver.show', $delivery->delivery_id) }}" aria-label="{{ __('Back') }}"><svg class="i"><use href="#i-back"/></svg></a>
            <h1>{{ __('Proof of delivery') }} <span class="sub">{{ $shipment->reference_no }}</span></h1>
        </header>
    </x-slot:header>

    <form method="POST" action="{{ route('driver.deliver', $delivery->delivery_id) }}" enctype="multipart/form-data" data-driver-step novalidate>
        @csrf
        <input type="hidden" name="lat"><input type="hidden" name="lng">
        <div class="section">
            <div class="field" data-photo-picker>
                <label for="podPhotos">{{ __('Photos of the cargo') }} <span class="req">*</span></label>
                <div class="photos" data-photo-grid>
                    <label class="photo-add"><svg class="i"><use href="#i-camera"/></svg>{{ __('Add photo') }}
                        <input id="podPhotos" type="file" name="photos[]" accept="image/*" capture="environment" multiple data-max="6"></label>
                </div>
                <span class="hint">{{ __('Show the container numbers and the unloaded cargo. Up to 6 photos.') }}</span>
                @error('photos')<span class="err-text">{{ $message }}</span>@enderror
                @error('photos.*')<span class="err-text">{{ $message }}</span>@enderror
            </div>

            <div class="field">
                <label for="receivedBy">{{ __('Received by') }} <span class="req">*</span></label>
                <input id="receivedBy" class="input" name="received_by" maxlength="100" autocomplete="off" required
                    value="{{ old('received_by', trim(explode('·', (string) $delivery->receiving_contact)[0])) }}">
                @error('received_by')<span class="err-text">{{ $message }}</span>@enderror
            </div>

            <div class="field">
                <label for="sigPad">{{ __("Receiver's signature") }} <span class="req">*</span></label>
                <canvas class="sig" id="sigPad" data-signature="sigValue" aria-label="{{ __('Signature pad: draw with your finger') }}"></canvas>
                <input type="hidden" name="signature" id="sigValue">
                <div class="sig-row"><span>{{ __('Ask the receiver to sign with a finger.') }}</span>
                    <button type="button" class="link-btn" data-signature-clear="sigPad">{{ __('Clear') }}</button></div>
                <span class="err-text" data-signature-error @error('signature') @else hidden @enderror>@error('signature'){{ $message }}@enderror</span>
            </div>

            <label class="check"><input type="checkbox" name="seals_intact" value="1" @checked(old('seals_intact', true))> {{ __('All containers delivered with seals intact') }}</label>

            <div class="field">
                <label for="podRemarks">{{ __('Remarks (optional)') }}</label>
                <textarea id="podRemarks" class="input" name="remarks" maxlength="500" placeholder="{{ __('e.g. 3 cartons dented, noted on the delivery receipt') }}">{{ old('remarks') }}</textarea>
                @error('remarks')<span class="err-text">{{ $message }}</span>@enderror
            </div>

            <div class="meta">
                <span><svg class="i sm"><use href="#i-clock"/></svg>{{ now()->translatedFormat('M j, g:i A') }}</span>
                <span><svg class="i sm"><use href="#i-gps"/></svg><span data-gps-text>{{ __('Getting location…') }}</span></span>
            </div>
        </div>
        <div class="sticky">
            <button class="btn btn-accent btn-block" type="submit"><svg class="i"><use href="#i-check"/></svg> {{ __('Mark as delivered') }}</button>
        </div>
    </form>
</x-driver-layout>

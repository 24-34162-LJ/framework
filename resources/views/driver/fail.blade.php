{{--
    FILE PURPOSE
    File   : resources/views/driver/fail.blade.php
    Feature: Driver role
    Purpose: Report a failed delivery attempt: reason, photo, details. The office plans another attempt.
--}}
<x-driver-layout :title="__('Can\'t deliver')">
    <x-slot:header>
        <header class="appbar">
            <a class="icon-btn" href="{{ route('driver.show', $delivery->delivery_id) }}" aria-label="{{ __('Back') }}"><svg class="i"><use href="#i-back"/></svg></a>
            <h1>{{ __("Can't deliver") }} <span class="sub">{{ $shipment->reference_no }} · {{ $shipment->client?->client_name }}</span></h1>
        </header>
    </x-slot:header>

    <form method="POST" action="{{ route('driver.fail', $delivery->delivery_id) }}" enctype="multipart/form-data" data-driver-step novalidate>
        @csrf
        <input type="hidden" name="lat"><input type="hidden" name="lng">
        <div class="section">
            <fieldset class="field">
                <legend>{{ __('What happened?') }} <span class="req">*</span></legend>
                <div class="reasons">
                    @foreach (\App\Models\DeliveryEvent::FAIL_REASONS as $key => $label)
                        <label class="reason"><input type="radio" name="reason" value="{{ $key }}" @checked(old('reason') === $key) required> {{ __($label) }}</label>
                    @endforeach
                </div>
                @error('reason')<span class="err-text">{{ $message }}</span>@enderror
            </fieldset>

            <div class="field" data-photo-picker>
                <label for="failPhotos">{{ __('Photo') }} <span class="req">*</span></label>
                <div class="photos" data-photo-grid>
                    <label class="photo-add"><svg class="i"><use href="#i-camera"/></svg>{{ __('Add photo') }}
                        <input id="failPhotos" type="file" name="photos[]" accept="image/*" capture="environment" multiple data-max="4"></label>
                </div>
                @error('photos')<span class="err-text">{{ $message }}</span>@enderror
                @error('photos.*')<span class="err-text">{{ $message }}</span>@enderror
            </div>

            <div class="field">
                <label for="failNote">{{ __('Details') }}</label>
                <textarea id="failNote" class="input" name="note" maxlength="500" placeholder="{{ __('e.g. Guard says receiving is closed today. Come back tomorrow 8 AM.') }}">{{ old('note') }}</textarea>
                @error('note')<span class="err-text">{{ $message }}</span>@enderror
            </div>

            <div class="note"><svg class="i sm"><use href="#i-info"/></svg>
                <span>{{ __('The office and the client are notified. The office decides when to try again.') }}</span></div>
        </div>
        <div class="sticky">
            <button class="btn btn-danger btn-block" type="submit"><svg class="i"><use href="#i-alert"/></svg> {{ __('Report failed attempt') }}</button>
        </div>
    </form>
</x-driver-layout>

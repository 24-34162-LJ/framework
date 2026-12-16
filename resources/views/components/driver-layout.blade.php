{{--
    FILE PURPOSE
    File   : resources/views/components/driver-layout.blade.php
    Feature: Driver role
    Purpose: Phone-first page frame for drivers: no office sidebar, a top bar, flash messages and
             a bottom navigation (Deliveries, Notifications, Account). See docs/design/driver-screens.html.
--}}
@props(['title', 'active' => 'deliveries'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <x-pwa-head />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#395886">
    <title>{{ $title }} | AstraTrack</title>
    <x-js-i18n />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/phone_input.css') }}?v=1" rel="stylesheet">
    <link href="{{ asset('assets/css/client_picker.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/driver.css') }}?v=35" rel="stylesheet">
    {{-- in <head> so it runs before every deferred page script that polls (delivery map, shipment pages) --}}
    <script src="{{ asset('assets/js/live_poll.js') }}?v=1" defer></script>
</head>
<body>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <symbol id="i-truck" viewBox="0 0 24 24"><path d="M10 17h4V5H2v12h3"/><path d="M14 9h4l4 4v4h-3"/><circle cx="7.5" cy="17.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></symbol>
        <symbol id="i-pin" viewBox="0 0 24 24"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></symbol>
        <symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2Z"/></symbol>
        <symbol id="i-back" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></symbol>
        <symbol id="i-chev" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
        <symbol id="i-nav" viewBox="0 0 24 24"><path d="m3 11 19-9-9 19-2-8-8-2Z"/></symbol>
        <symbol id="i-camera" viewBox="0 0 24 24"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3Z"/><circle cx="12" cy="13" r="3"/></symbol>
        <symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
        <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></symbol>
        <symbol id="i-gps" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="7"/></symbol>
        <symbol id="i-list" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></symbol>
        <symbol id="i-bell" viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></symbol>
        <symbol id="i-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>
        <symbol id="i-alert" viewBox="0 0 24 24"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></symbol>
        <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></symbol>
        <symbol id="i-box" viewBox="0 0 24 24"><path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5M12 13v8"/></symbol>
        <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></symbol>
    </svg>

    <div class="d-shell">
        {{ $header ?? '' }}

        @if (session('success'))
            <div class="flash ok" role="status"><svg class="i sm"><use href="#i-check"/></svg><span>{{ session('success') }}</span></div>
        @endif
        @if (session('error'))
            <div class="flash err" role="alert"><svg class="i sm"><use href="#i-alert"/></svg><span>{{ session('error') }}</span></div>
        @endif

        <main id="mainContent">
            {{ $slot }}
        </main>
    </div>

    @php($me = auth()->user())
    @if ($me && $me->needsDriverProfile() && ! request()->routeIs('account'))
        @php($onboardErrors = $errors->getBag('details'))
        {{-- First sign-in: the driver must give a mobile number, trucking company and plate before working. --}}
        <dialog class="onboard" data-onboard aria-labelledby="onboardTitle">
            <form method="post" action="{{ route('account.details') }}" novalidate>
                @csrf
                <input type="hidden" name="onboarding" value="1">
                <input type="hidden" name="full_name" value="{{ $me->full_name }}">
                @if ($me->sms_enabled)<input type="hidden" name="sms_enabled" value="1">@endif
                <header class="onboard-head">
                    <h2 id="onboardTitle">{{ __('Complete your driver details') }}</h2>
                    <p class="hint">{{ __('The office needs these to assign deliveries to you and to reach you on the road.') }}</p>
                </header>
                <div class="onboard-body">
                    <div class="field">
                        <label for="obPhone">{{ __('Mobile number') }} <span class="req">*</span></label>
                        <input class="input" id="obPhone" type="tel" name="phone" value="{{ old('phone', $me->phone) }}" maxlength="20" placeholder="09171234567" autocomplete="tel" required @if ($onboardErrors->has('phone')) aria-invalid="true" @endif>
                        @if ($onboardErrors->has('phone'))<span class="err-text">{{ $onboardErrors->first('phone') }}</span>@endif
                    </div>
                    <div class="field">
                        <label for="obTrucker">{{ __('Trucking company') }} <span class="req">*</span></label>
                        <input class="input" id="obTrucker" type="text" name="trucking_company" value="{{ old('trucking_company', $me->trucking_company) }}" maxlength="100" list="truckerList" autocomplete="off" required @if ($onboardErrors->has('trucking_company')) aria-invalid="true" @endif>
                        @if ($onboardErrors->has('trucking_company'))<span class="err-text">{{ $onboardErrors->first('trucking_company') }}</span>@endif
                    </div>
                    <div class="field">
                        <label for="obPlate">{{ __('Plate No.') }} <span class="req">*</span></label>
                        <input class="input" id="obPlate" type="text" name="plate_no" value="{{ old('plate_no', $me->plate_no) }}" maxlength="20" pattern="[A-Za-z]{3}[ -]?[0-9]{3,4}" title="{{ __('LTO plate: 3 letters and 3 or 4 numbers, e.g. ABC 1234') }}" placeholder="ABC 1234" autocapitalize="characters" required @if ($onboardErrors->has('plate_no')) aria-invalid="true" @endif>
                        @if ($onboardErrors->has('plate_no'))<span class="err-text">{{ $onboardErrors->first('plate_no') }}</span>@endif
                    </div>
                </div>
                <footer class="onboard-foot">
                    <button type="submit" form="onboardLogout" class="btn">{{ __('Logout') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('Save and continue') }}</button>
                </footer>
            </form>
            <form method="post" action="{{ route('logout') }}" id="onboardLogout">@csrf</form>
        </dialog>
        @include('driver._trucker_list')
    @endif

    <nav class="bottomnav" aria-label="{{ __('Driver navigation') }}">
        <div class="nav-brand"><svg class="i"><use href="#i-truck"/></svg><span>AstraTrack<small>{{ __('Driver') }}</small></span></div>
        <a href="{{ route('driver.index') }}" @if ($active === 'deliveries') aria-current="page" @endif><svg class="i"><use href="#i-list"/></svg>{{ __('Deliveries') }}</a>
        <a href="{{ route('notifications.index') }}" @if ($active === 'notifications') aria-current="page" @endif><svg class="i"><use href="#i-bell"/></svg>{{ __('Notifications') }}</a>
        <a href="{{ route('account') }}" @if ($active === 'account') aria-current="page" @endif><svg class="i"><use href="#i-user"/></svg>{{ __('Account') }}</a>
    </nav>
    <script src="{{ asset('assets/js/phone_input.js') }}?v=3" defer></script>
    <script src="{{ asset('assets/js/form_suggest.js') }}?v=7" defer></script>
    <script src="{{ asset('assets/js/busy_forms.js') }}?v=1" defer></script>
    <script src="{{ asset('assets/js/nav_progress.js') }}?v=2" defer></script>
    <script src="{{ asset('assets/js/driver.js') }}?v=5" defer></script>
</body>
</html>

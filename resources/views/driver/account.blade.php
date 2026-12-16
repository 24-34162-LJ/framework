{{--
    FILE PURPOSE
    File   : resources/views/driver/account.blade.php
    Feature: Driver role
    Purpose: The driver's My Account page, in the same frame as the other driver pages: profile,
             name and mobile number, WhatsApp switch, password change and sign out.
--}}

@php
    $initials = collect(preg_split('/\s+/', trim((string) $user->full_name)))->filter()->take(2)
        ->map(fn($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $detailErrors = $errors->getBag('details');
    $passwordErrors = $errors->getBag('password');
@endphp

<x-driver-layout :title="__('My Account')" active="account">
    <x-slot:header>
        <header class="appbar">
            <div style="flex:1">
                <h1>{{ __('My Account') }}</h1>
                <div class="sub">{{ __('Driver') }}</div>
            </div>
        </header>
    </x-slot:header>

    <div class="section acct-section">
        <section class="panel">
            <div class="contact">
                <span class="avatar">{{ $initials !== '' ? $initials : 'U' }}</span>
                <div class="who"><b>{{ $user->full_name }}</b><span>{{ $user->email }}</span></div>
            </div>
        </section>

        <section class="panel" aria-labelledby="acctDetailsTitle">
            <h2 id="acctDetailsTitle">{{ __('Account details') }}</h2>
            @if (session('account_success'))
                <div class="flash ok" role="status"><svg class="i sm"><use href="#i-check"/></svg><span>{{ session('account_success') }}</span></div>
            @endif
            <form method="post" action="{{ route('account.details') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="acctName">{{ __('Full name') }}</label>
                    <input class="input" id="acctName" type="text" name="full_name" value="{{ old('full_name', $user->full_name) }}" maxlength="100" required autocomplete="name" @if ($detailErrors->has('full_name')) aria-invalid="true" @endif>
                    @if ($detailErrors->has('full_name'))<span class="err-text">{{ $detailErrors->first('full_name') }}</span>@endif
                </div>
                <div class="field">
                    <label for="acctEmail">{{ __('Email') }}</label>
                    <input class="input" id="acctEmail" type="email" value="{{ $user->email }}" readonly aria-readonly="true">
                    <span class="hint">{{ __('Ask an administrator to change your email.') }}</span>
                </div>
                <div class="field">
                    <label for="acctPhone">{{ __('Mobile number') }} <span class="req">*</span></label>
                    <input class="input" id="acctPhone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="20" placeholder="09171234567" autocomplete="tel" required @if ($detailErrors->has('phone')) aria-invalid="true" @endif>
                    @if ($detailErrors->has('phone'))<span class="err-text">{{ $detailErrors->first('phone') }}</span>@endif
                </div>
                <div class="field">
                    <label for="acctTrucker">{{ __('Trucking company') }} <span class="req">*</span></label>
                    <input class="input" id="acctTrucker" type="text" name="trucking_company" value="{{ old('trucking_company', $user->trucking_company) }}" maxlength="100" required list="truckerList" autocomplete="off" @if ($detailErrors->has('trucking_company')) aria-invalid="true" @endif>
                    @if ($detailErrors->has('trucking_company'))<span class="err-text">{{ $detailErrors->first('trucking_company') }}</span>@endif
                </div>
                <div class="field">
                    <label for="acctPlate">{{ __('Plate No.') }} <span class="req">*</span></label>
                    <input class="input" id="acctPlate" type="text" name="plate_no" value="{{ old('plate_no', $user->plate_no) }}" maxlength="20" pattern="[A-Za-z]{3}[ -]?[0-9]{3,4}" title="{{ __('LTO plate: 3 letters and 3 or 4 numbers, e.g. ABC 1234') }}" required placeholder="ABC 1234" autocapitalize="characters" @if ($detailErrors->has('plate_no')) aria-invalid="true" @endif>
                    @if ($detailErrors->has('plate_no'))<span class="err-text">{{ $detailErrors->first('plate_no') }}</span>@else<span class="hint">{{ __('The office sees this when they assign you a delivery.') }}</span>@endif
                </div>
                <label class="check">
                    <input type="checkbox" name="sms_enabled" value="1" @checked(old('sms_enabled', $user->sms_enabled && $user->phone))>
                    <span>{{ __('WhatsApp notifications') }}</span>
                </label>
                <button type="submit" class="btn btn-primary btn-block">{{ __('Save details') }}</button>
            </form>
        </section>

        <section class="panel" aria-labelledby="acctPasswordTitle">
            <h2 id="acctPasswordTitle">{{ __('Change password') }}</h2>
            <p class="hint">{{ __('Changing it signs you out on your other devices.') }}</p>
            @if (session('password_success'))
                <div class="flash ok" role="status"><svg class="i sm"><use href="#i-check"/></svg><span>{{ session('password_success') }}</span></div>
            @endif
            <form method="post" action="{{ route('account.password') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="acctCurrent">{{ __('Current password') }}</label>
                    <input class="input" id="acctCurrent" type="password" name="current_password" required autocomplete="current-password" @if ($passwordErrors->has('current_password')) aria-invalid="true" @endif>
                    @if ($passwordErrors->has('current_password'))<span class="err-text">{{ $passwordErrors->first('current_password') }}</span>@endif
                </div>
                <div class="field">
                    <label for="acctNew">{{ __('New password') }}</label>
                    <input class="input" id="acctNew" type="password" name="password" required minlength="10" maxlength="72" autocomplete="new-password" @if ($passwordErrors->has('password')) aria-invalid="true" @endif>
                    @if ($passwordErrors->has('password'))<span class="err-text">{{ $passwordErrors->first('password') }}</span>@else<span class="hint">{{ \App\Rules\StrongPassword::HINT }}</span>@endif
                </div>
                <div class="field">
                    <label for="acctConfirm">{{ __('Confirm new password') }}</label>
                    <input class="input" id="acctConfirm" type="password" name="password_confirmation" required minlength="10" maxlength="72" autocomplete="new-password">
                </div>
                <button type="submit" class="btn btn-primary btn-block">{{ __('Change password') }}</button>
            </form>
        </section>

        <form method="post" action="{{ route('logout') }}" class="acct-logout">@csrf
            <button type="submit" class="btn btn-danger-ghost btn-block"><svg class="i"><use href="#i-logout"/></svg>{{ __('Logout') }}</button>
        </form>
    </div>
    @include('driver._trucker_list')
</x-driver-layout>

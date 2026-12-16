{{--
    FILE PURPOSE
    File   : resources/views/client/profile/show.blade.php
    Feature: Client portal
    Purpose: Client My Profile page (includes the ID verification panel).
--}}

<x-app-layout title="{{ __('My Profile') }}" active="profile" profile-header>
    @push('styles')
        <link href="{{ asset('assets/css/client_dashbroad.css') }}?v=13" rel="stylesheet">
        <link href="{{ asset('assets/css/client_profile.css') }}?v=18" rel="stylesheet">
        <link href="{{ asset('assets/css/identity.css') }}?v=16" rel="stylesheet">
    @endpush

    @php($idVerified = (bool) ($identity['companyVerified'] ?? false))
    <div class="profile-content client-profile-content idv-client">
        {{-- An unfinished ID check comes first; once verified it moves below the details. --}}
        @if ($identity && !$idVerified)
            @include('client.identity.panel', $identity)
        @endif

        @if (session('success') && session('success') !== 'Contact settings saved.')
            <p class="profile-alert profile-alert-ok" role="status">{{ session('success') }}</p>
        @endif
        <div class="profile-columns">
        <div class="profile-column">
        @foreach ([['Account details', $accountFields, 'Account status'], ['Company details', $companyFields, 'Company status']] as [$section, $fields, $statusLabel])
            <section class="profile-card" aria-labelledby="{{ \Illuminate\Support\Str::slug($section) }}-heading">
                <header class="profile-card-head">
                    <h2 id="{{ \Illuminate\Support\Str::slug($section) }}-heading">{{ $section }}</h2>
                    @if (filled($fields[$statusLabel]))
                        <span class="profile-status{{ $fields[$statusLabel] === 'Active' ? ' is-active' : '' }}"><span
                                class="profile-sr">{{ __((string) ($statusLabel)) }}: </span>{{ __((string) ($fields[$statusLabel])) }}</span>
                    @endif
                </header>
                <dl class="profile-grid">
                    @foreach (\Illuminate\Support\Arr::except($fields, [$statusLabel]) as $label => $value)
                        <div class="profile-field{{ $label === 'Office address' ? ' profile-field-wide' : '' }}">
                            <dt>{{ __((string) ($label)) }}</dt>
                            <dd @class(['is-empty' => blank($value)])>{{ filled($value) ? $value : __('Not provided') }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($section === 'Company details' && $client)
                    @php($companyErrors = $errors->getBag('company'))
                    <details class="profile-edit" id="company" @if ($companyErrors->any()) open @endif>
                        <summary class="profile-btn">{{ __('Edit company details') }}</summary>
                        <form method="post" action="{{ route('client.profile.company') }}" class="profile-form profile-company-form" novalidate>
                            @csrf
                            @if ($companyErrors->any())
                                <p class="profile-alert profile-alert-error" role="alert">{{ $companyErrors->first() }}</p>
                            @endif
                            <div class="profile-form-field">
                                <label for="coContact">{{ __('Company contact person') }}</label>
                                <input id="coContact" name="contact_person" maxlength="100" required value="{{ old('contact_person', $client->contact_person) }}">
                            </div>
                            <div class="profile-form-field">
                                <label for="coAddress">{{ __('Office address') }}</label>
                                <input id="coAddress" name="address" maxlength="255" value="{{ old('address', $client->address) }}">
                                <small>{{ __('For papers and billing. Deliveries go to your delivery addresses below.') }}</small>
                            </div>
                            <p class="profile-note profile-form-wide">{{ __('The company name and email appear on your bills and customs papers. A change is sent to Astra Cargo to check first.') }}</p>
                            <div class="profile-form-field">
                                <label for="coName">{{ __('New company name') }} <span class="profile-optional">{{ __('Optional') }}</span></label>
                                <input id="coName" name="requested_name" maxlength="150" value="{{ old('requested_name') }}" placeholder="{{ $client->client_name }}">
                            </div>
                            <div class="profile-form-field">
                                <label for="coEmail">{{ __('New company email') }} <span class="profile-optional">{{ __('Optional') }}</span></label>
                                <input id="coEmail" name="requested_email" type="email" maxlength="150" value="{{ old('requested_email') }}" placeholder="{{ $client->email }}">
                            </div>
                            <div class="profile-form-actions profile-form-wide">
                                <button type="submit" class="profile-save">{{ __('Save company details') }}</button>
                                <button type="button" class="profile-btn" onclick="this.closest('details').open = false">{{ __('Cancel') }}</button>
                            </div>
                        </form>
                    </details>
                @endif
            </section>
        @endforeach

        @if ($client)
            <section class="profile-card" id="addresses" aria-labelledby="addresses-heading">
                <header class="profile-card-head">
                    <h2 id="addresses-heading">{{ __('Delivery addresses') }}</h2>
                    <button type="button" class="profile-btn" data-address-add>{{ __('+ Add address') }}</button>
                </header>
                <p class="profile-note">{{ __('Where we deliver your cargo. Our office picks one when scheduling a delivery, and the driver navigates to its pin.') }}</p>
                @if ($errors->getBag('address')->has('address'))
                    <p class="profile-alert profile-alert-error" role="alert">{{ $errors->getBag('address')->first('address') }}</p>
                @endif
                <ul class="addr-list">
                    @forelse ($addresses as $address)
                        <li class="addr-item">
                            <div>
                                <strong>{{ $address->label }}</strong>
                                @if ($address->is_default)<span class="profile-status is-active">{{ __('Default') }}</span>@endif
                                <p>{{ $address->fullAddress() }}</p>
                                @if ($address->landmark)<p class="addr-sub">{{ $address->landmark }}</p>@endif
                                @if ($address->contact_name || $address->contact_phone)
                                    <p class="addr-sub">{{ __('Receiver') }}: {{ implode(' · ', array_filter([$address->contact_name, \App\Support\PhoneNumber::display($address->contact_phone)])) }}</p>
                                @endif
                                <a class="addr-sub" href="https://www.google.com/maps/search/?api=1&query={{ $address->lat }},{{ $address->lng }}" target="_blank" rel="noopener">{{ __('View pin on map') }}</a>
                            </div>
                            <div class="addr-actions">
                                <button type="button" class="profile-btn profile-btn-sm" data-address-edit='@json($address->toFormArray())'>{{ __('Edit') }}</button>
                                @unless ($address->is_default)
                                    <form method="post" action="{{ route('client.addresses.default', $address->address_id) }}">@csrf<button class="profile-btn profile-btn-sm">{{ __('Make default') }}</button></form>
                                    <form method="post" action="{{ route('client.addresses.delete', $address->address_id) }}" onsubmit="return confirm(@json(__('Delete this delivery address?')))">@csrf<button class="profile-btn profile-btn-sm profile-btn-danger">{{ __('Delete') }}</button></form>
                                @endunless
                            </div>
                        </li>
                    @empty
                        <li class="addr-item is-empty">{{ __('No delivery address yet. Add one so we know where to deliver.') }}</li>
                    @endforelse
                </ul>
            </section>
            @include('client.profile._address_dialog', ['required' => false])
        @endif

        @if ($identity && $idVerified)
            @include('client.identity.panel', $identity)
        @endif
        </div>

        <div class="profile-column">
        <section class="profile-card" aria-labelledby="sms-updates-heading">
            <div>
                <h2 id="sms-updates-heading">{{ __('SMS updates') }}</h2>
                <p class="profile-note">{{ __('We text you when your shipment status changes, a document is requested or rejected, and when a shipment request is accepted or declined. Emails are sent to') }} {{ auth()->user()->email }}.</p>
            </div>
            @if (session('success') === 'Contact settings saved.')
                <p class="profile-alert profile-alert-ok" role="status">{{ __('Contact settings saved.') }}</p>
            @endif
            <form method="post" action="{{ route('client.profile.contact') }}" class="profile-form" novalidate>
                @csrf
                <div class="profile-form-field">
                    <label for="profilePhone">{{ __('Mobile number') }}</label>
                    <input id="profilePhone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20"
                        placeholder="09171234567" value="{{ old('phone', $contact['phone'] ?? '') }}"
                        @error('phone') aria-invalid="true" aria-describedby="profilePhoneError" @enderror>
                    @error('phone')
                        <small id="profilePhoneError" class="profile-error">{{ $message }}</small>
                    @else
                        <small>{{ __('Leave blank to use your company\'s mobile number.') }}</small>
                    @enderror
                </div>
                <label class="profile-check">
                    <input type="checkbox" name="sms_enabled" value="1" @checked(old('sms_enabled', $errors->any() ? null : $contact['sms_enabled']))>
                    <span>{{ __('Send me SMS updates') }}</span>
                </label>
                <div><button type="submit" class="profile-save">{{ __('Save') }}</button></div>
            </form>
        </section>

        @php($passwordErrors = $errors->getBag('password'))
        <section class="profile-card" id="password" aria-labelledby="change-password-heading">
            <div>
                <h2 id="change-password-heading">{{ __('Change password') }}</h2>
                <p class="profile-note">{{ __('Changing it signs you out on your other devices.') }}</p>
            </div>
            @if (session('password_success'))
                <p class="profile-alert profile-alert-ok" role="status">{{ session('password_success') }}</p>
            @endif
            <form method="post" action="{{ route('client.profile.password') }}" class="profile-form" novalidate>
                @csrf
                <div class="profile-form-field">
                    <label for="currentPassword">{{ __('Current password') }}</label>
                    <input id="currentPassword" name="current_password" type="password" autocomplete="current-password" required
                        @if ($passwordErrors->has('current_password')) aria-invalid="true" aria-describedby="currentPasswordError" @endif>
                    @if ($passwordErrors->has('current_password'))
                        <small id="currentPasswordError" class="profile-error">{{ $passwordErrors->first('current_password') }}</small>
                    @endif
                </div>
                <div class="profile-form-field">
                    <label for="newPassword">{{ __('New password') }}</label>
                    <input id="newPassword" name="password" type="password" autocomplete="new-password" required
                        minlength="{{ \App\Rules\StrongPassword::MIN }}" maxlength="{{ \App\Rules\StrongPassword::MAX }}"
                        @if ($passwordErrors->has('password')) aria-invalid="true" aria-describedby="newPasswordError" @endif>
                    @if ($passwordErrors->has('password'))
                        <small id="newPasswordError" class="profile-error">{{ $passwordErrors->first('password') }}</small>
                    @else
                        <small>{{ \App\Rules\StrongPassword::HINT }}</small>
                    @endif
                </div>
                <div class="profile-form-field">
                    <label for="confirmPassword">{{ __('Confirm new password') }}</label>
                    <input id="confirmPassword" name="password_confirmation" type="password" autocomplete="new-password" required
                        maxlength="{{ \App\Rules\StrongPassword::MAX }}">
                </div>
                <div><button type="submit" class="profile-save">{{ __('Change password') }}</button></div>
            </form>
        </section>
        </div>
        </div>
    </div>
</x-app-layout>

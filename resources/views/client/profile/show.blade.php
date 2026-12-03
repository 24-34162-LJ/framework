{{--
    FILE PURPOSE
    File   : resources/views/client/profile/show.blade.php
    Feature: Client portal
    Purpose: Client My Profile page (includes the ID verification panel).
--}}

<x-app-layout title="My Profile" active="profile" profile-header>
    @push('styles')
        <link href="{{ asset('assets/css/client_dashbroad.css') }}?v=13" rel="stylesheet">
        <link href="{{ asset('assets/css/client_profile.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/identity.css') }}?v=14" rel="stylesheet">
    @endpush

    @php($idVerified = (bool) ($identity['companyVerified'] ?? false))
    <div class="profile-content client-profile-content idv-client">
        {{-- An unfinished ID check comes first; once verified it moves below the details. --}}
        @if ($identity && !$idVerified)
            @include('client.identity.panel', $identity)
        @endif

        <div class="profile-columns">
        <div class="profile-column">
        @foreach ([['Account details', $accountFields, 'Account status'], ['Company details', $companyFields, 'Company status']] as [$section, $fields, $statusLabel])
            <section class="profile-card" aria-labelledby="{{ \Illuminate\Support\Str::slug($section) }}-heading">
                <header class="profile-card-head">
                    <h2 id="{{ \Illuminate\Support\Str::slug($section) }}-heading">{{ $section }}</h2>
                    @if (filled($fields[$statusLabel]))
                        <span class="profile-status{{ $fields[$statusLabel] === 'Active' ? ' is-active' : '' }}"><span
                                class="profile-sr">{{ $statusLabel }}: </span>{{ $fields[$statusLabel] }}</span>
                    @endif
                </header>
                <dl class="profile-grid">
                    @foreach (\Illuminate\Support\Arr::except($fields, [$statusLabel]) as $label => $value)
                        <div class="profile-field{{ $label === 'Address' ? ' profile-field-wide' : '' }}">
                            <dt>{{ $label }}</dt>
                            <dd @class(['is-empty' => blank($value)])>{{ filled($value) ? $value : 'Not provided' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($section === 'Company details')
                    <p class="profile-note">To update your company details, please contact Astra Cargo.</p>
                @endif
            </section>
        @endforeach

        @if ($identity && $idVerified)
            @include('client.identity.panel', $identity)
        @endif
        </div>

        <div class="profile-column">
        <section class="profile-card" aria-labelledby="sms-updates-heading">
            <div>
                <h2 id="sms-updates-heading">SMS updates</h2>
                <p class="profile-note">We text you when your shipment status changes, a document is requested or rejected, and when a
                    shipment request is accepted or declined. Emails are sent to {{ auth()->user()->email }}.</p>
            </div>
            @if (session('success') === 'Contact settings saved.')
                <p class="profile-alert profile-alert-ok" role="status">Contact settings saved.</p>
            @endif
            <form method="post" action="{{ route('client.profile.contact') }}" class="profile-form" novalidate>
                @csrf
                <div class="profile-form-field">
                    <label for="profilePhone">Mobile number</label>
                    <input id="profilePhone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20"
                        placeholder="09171234567" value="{{ old('phone', $contact['phone'] ? '0' . substr($contact['phone'], 2) : '') }}"
                        @error('phone') aria-invalid="true" aria-describedby="profilePhoneError" @enderror>
                    @error('phone')
                        <small id="profilePhoneError" class="profile-error">{{ $message }}</small>
                    @else
                        <small>Leave blank to use your company's mobile number.</small>
                    @enderror
                </div>
                <label class="profile-check">
                    <input type="checkbox" name="sms_enabled" value="1" @checked(old('sms_enabled', $errors->any() ? null : $contact['sms_enabled']))>
                    <span>Send me SMS updates</span>
                </label>
                <div><button type="submit" class="profile-save">Save</button></div>
            </form>
        </section>

        @php($passwordErrors = $errors->getBag('password'))
        <section class="profile-card" id="password" aria-labelledby="change-password-heading">
            <div>
                <h2 id="change-password-heading">Change password</h2>
                <p class="profile-note">Changing it signs you out on your other devices.</p>
            </div>
            @if (session('password_success'))
                <p class="profile-alert profile-alert-ok" role="status">{{ session('password_success') }}</p>
            @endif
            <form method="post" action="{{ route('client.profile.password') }}" class="profile-form" novalidate>
                @csrf
                <div class="profile-form-field">
                    <label for="currentPassword">Current password</label>
                    <input id="currentPassword" name="current_password" type="password" autocomplete="current-password" required
                        @if ($passwordErrors->has('current_password')) aria-invalid="true" aria-describedby="currentPasswordError" @endif>
                    @if ($passwordErrors->has('current_password'))
                        <small id="currentPasswordError" class="profile-error">{{ $passwordErrors->first('current_password') }}</small>
                    @endif
                </div>
                <div class="profile-form-field">
                    <label for="newPassword">New password</label>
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
                    <label for="confirmPassword">Confirm new password</label>
                    <input id="confirmPassword" name="password_confirmation" type="password" autocomplete="new-password" required
                        maxlength="{{ \App\Rules\StrongPassword::MAX }}">
                </div>
                <div><button type="submit" class="profile-save">Change password</button></div>
            </form>
        </section>
        </div>
        </div>
    </div>
</x-app-layout>

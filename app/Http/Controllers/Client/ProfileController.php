<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Client/ProfileController.php
 * Feature: Client portal
 * Purpose: Client "My Profile" page and saving the client's contact / SMS settings.
 */

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Identity\IdentityVerificationService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request, IdentityVerificationService $identityService): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->status !== 'active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $user->load('client');
        $client = $user->client;

        $accountFields = [
            'Full name' => $user->full_name,
            'Login email' => $user->email,
            'Account status' => ucfirst((string) $user->status),
            'Member since' => $user->created_at ? Carbon::parse($user->created_at)->format('M d, Y') : null,
        ];
        $companyFields = [
            'Company name' => $client?->client_name,
            'Company contact' => $client?->contact_person,
            'Company email' => $client?->email,
            // No company phone yet: show the mobile the client gave for SMS, so the office can still call.
            'Phone' => $client?->phone ? PhoneNumber::display($client->phone)
                : ($user->phone ? PhoneNumber::display($user->phone).' '.__('(your mobile)') : null),
            'Office address' => $client?->address,
            'Company status' => $client?->status ? ucfirst((string) $client->status) : null,
        ];

        $contact = ['phone' => $user->phone, 'sms_enabled' => (bool) ($user->sms_enabled ?? true)];

        // ID verification panel; skipped (not fatal) if its table is missing, e.g. before migrating.
        $identity = rescue(fn () => $identityService->panelData($user), null, false);

        $addresses = $client ? $client->addresses()->get() : collect();

        return view('client.profile.show', compact('accountFields', 'companyFields', 'contact', 'identity', 'client', 'addresses'));
    }

    /** Save the client's own mobile number and SMS on/off choice (used for SMS notifications). */
    public function updateContact(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! PhoneNumber::isValid((string) $value)) {
                    $fail(__('Enter a valid mobile number, e.g. 09171234567 or +1 202 555 0123.'));
                }
            }, new \App\Rules\UniquePhone($request->user()->user_id, null, $request->user()->role === 'client' ? $request->user()->client_id : null)],
            'sms_enabled' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $user->phone = PhoneNumber::normalizeInternational($data['phone'] ?? null);
        $user->sms_enabled = $request->boolean('sms_enabled');
        $user->save();

        $activity->record($user, 'Profile Update', 'Contact settings updated (SMS '.($user->sms_enabled ? 'on' : 'off').')');

        return back()->with('success', __('Contact settings saved.'));
    }

    /**
     * Company details. The contact person and office address are saved at once (the mobile number
     * is edited once, in the SMS card, and shows as the company phone when it has none).
     * The company name and email are used on bills and customs papers, so a change there is sent
     * to the office as a request; Astra Cargo updates them after checking.
     */
    public function updateCompany(Request $request, ActivityLogger $activity, \App\Services\NotificationService $notifications): RedirectResponse
    {
        $user = $request->user();
        $client = $user->client ?? abort(403);
        $data = $request->validateWithBag('company', [
            'contact_person' => ['required', 'string', 'min:2', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'requested_name' => ['nullable', 'string', 'max:150'],
            'requested_email' => ['nullable', 'email', 'max:150'],
        ], ['contact_person.required' => __('Enter the company contact person.')]);

        $clean = fn (?string $v): ?string => filled($v) ? trim((string) preg_replace('/\s+/u', ' ', $v)) : null;
        $client->contact_person = $clean($data['contact_person']);
        $client->address = $clean($data['address'] ?? null);
        $client->save();
        $activity->record($user, 'Profile Update', 'Company details updated by the client');

        $requests = array_filter([
            'name' => ($name = $clean($data['requested_name'] ?? null)) && $name !== $client->client_name ? 'company name to "'.$name.'"' : null,
            'email' => ($email = $clean($data['requested_email'] ?? null)) && mb_strtolower($email) !== mb_strtolower((string) $client->email) ? 'company email to '.mb_strtolower($email) : null,
        ]);
        if ($requests !== []) {
            $notifications->forUsers(User::query()->where('status', 'active')->where('role', 'admin')->pluck('user_id'), $user, 'client_profile',
                'Company details change requested', $client->client_name.' asks to change the '.implode(' and the ', $requests).'.', null, null, (int) $client->client_id);
            $activity->record($user, 'Profile Update', 'Requested change: '.implode('; ', $requests));
        }

        return redirect()->route('client.profile')->withFragment('company')->with('success', $requests
            ? __('Company details saved. Astra Cargo will check and apply the new name or email.')
            : __('Company details saved.'));
    }

    /** Change the client's own password (same rules as My Account for admins and staff). */
    public function updatePassword(Request $request, \App\Services\PasswordChanger $passwords): RedirectResponse
    {
        $passwords->changeOwn($request);

        return redirect()->route('client.profile')->withFragment('password')
            ->with('password_success', 'Password changed. Any other devices signed in to your account were signed out.');
    }
}

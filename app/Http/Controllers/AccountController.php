<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/AccountController.php
 * Feature: Account
 * Purpose: "My Account" page for admins and staff: see their own account, edit name/phone/SMS,
 *          change their password, and see their recent activity. Opened from the user's name
 *          in the sidebar and in the top-right menu.
 */

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Shipment;
use App\Services\ActivityLogger;
use App\Services\PasswordChanger;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        // Drivers get their own page in the driver frame (no office activity list).
        if ($user->role === 'driver') {
            return view('driver.account', compact('user'));
        }
        $activity = ActivityLog::query()->where('performed_by', $user->user_id)
            ->orderByDesc('created_at')->orderByDesc('activity_id')->limit(10)->get();
        $openShipments = $user->role === 'staff'
            ? Shipment::query()->where('assigned_staff_id', $user->user_id)->whereNull('archived_at')
                ->whereHas('stage', fn ($stage) => $stage->where('is_closed', false))->count()
            : null;


        return view('account.show', compact('user', 'activity', 'openShipments'));
    }

    public function updateDetails(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $isDriver = $request->user()->role === 'driver';
        $data = $request->validateWithBag('details', [
            'full_name' => ['required', 'string', 'min:2', 'max:100'],
            // Drivers must be reachable and say which truck they drive: the office delivery form uses these.
            'trucking_company' => $isDriver ? ['required', 'string', 'max:100'] : ['prohibited'],
            'plate_no' => $isDriver ? ['required', 'string', 'max:20', new \App\Rules\PhPlateNumber] : ['prohibited'],
            'phone' => [$isDriver ? 'required' : 'nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! PhoneNumber::isValid((string) $value)) {
                    $fail(__('Enter a valid mobile number, e.g. 09171234567 or +1 202 555 0123.'));
                }
            }, new \App\Rules\UniquePhone($request->user()->user_id, null, $request->user()->role === 'client' ? $request->user()->client_id : null)],
            'sms_enabled' => ['nullable', 'boolean'],
        ], [
            'full_name.min' => __('Enter a full name with at least 2 characters.'),
            'phone.required' => __('Enter your mobile number so the office can call you.'),
            'trucking_company.required' => __('Enter the trucking company you drive for.'),
            'plate_no.required' => __('Enter the plate number of your truck.'),
        ]);

        $user = $request->user();
        $user->full_name = trim((string) preg_replace('/\s+/u', ' ', $data['full_name']));
        $user->phone = PhoneNumber::normalizeInternational($data['phone'] ?? null);
        $user->sms_enabled = $request->boolean('sms_enabled') && $user->phone !== null;
        if ($isDriver) {
            $user->trucking_company = trim((string) preg_replace('/\s+/u', ' ', $data['trucking_company']));
            $user->plate_no = \App\Support\PlateNumber::normalize($data['plate_no']);
        }
        $user->save();
        $logger->record($user, 'Profile Update', 'Own account details updated (SMS '.($user->sms_enabled ? 'on' : 'off').')');

        // The first-sign-in popup sends the driver back to the deliveries list.
        if ($isDriver && $request->boolean('onboarding')) {
            return redirect()->route('driver.index')->with('success', __('Thanks. Your driver details are saved.'));
        }

        return redirect()->route('account')->with('account_success', 'Account details saved.');
    }

    public function updatePassword(Request $request, PasswordChanger $passwords): RedirectResponse
    {
        $passwords->changeOwn($request);

        return redirect()->route('account')->withFragment('password')
            ->with('password_success', 'Password changed. Any other devices signed in to your account were signed out.');
    }
}

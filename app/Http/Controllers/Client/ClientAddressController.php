<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Client/ClientAddressController.php
 * Feature: Client delivery addresses
 * Purpose: A client saves the places where they receive cargo: the address in words plus a pin on
 *          the map (required, so the driver navigates to the exact gate). One address is the default;
 *          the office's Schedule Delivery form starts from it. A client keeps at least one address.
 */

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\ClientAddress;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClientAddressController extends Controller
{
    public const MAX_ADDRESSES = 10;

    /** Add a new address, or edit one of the client's own (address_id given). */
    public function save(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $clientId = $this->clientId($request);
        $data = $request->validateWithBag('address', [
            'address_id' => ['nullable', 'integer'],
            'label' => ['required', 'string', 'max:60'],
            'house_no' => ['nullable', 'string', 'max:50'],
            'street' => ['nullable', 'string', 'max:100'],
            'place' => ['required', 'string', 'max:150'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'lat' => ['required', 'numeric', 'between:4,22'],     // the Philippines
            'lng' => ['required', 'numeric', 'between:116,127'],
            'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! PhoneNumber::isValid((string) $value)) {
                    $fail(__('Enter a valid mobile number, e.g. 09171234567.'));
                }
            }],
            'is_default' => ['nullable', 'boolean'],
        ], [
            'label.required' => __('Give this address a name, e.g. Main warehouse.'),
            'place.required' => __('Enter the barangay and town.'),
            'lat.required' => __('Pin the exact delivery spot on the map.'),
            'lng.required' => __('Pin the exact delivery spot on the map.'),
            'lat.between' => __('The pin must be in the Philippines.'),
            'lng.between' => __('The pin must be in the Philippines.'),
        ]);

        $address = DB::transaction(function () use ($request, $clientId, $data): ClientAddress {
            $existing = ClientAddress::query()->where('client_id', $clientId)->lockForUpdate()->get();
            $address = ! empty($data['address_id'])
                ? $existing->firstWhere('address_id', (int) $data['address_id']) ?? abort(404)
                : new ClientAddress(['client_id' => $clientId]);
            if (! $address->exists && $existing->count() >= self::MAX_ADDRESSES) {
                throw ValidationException::withMessages(['label' => __('You can save up to :n addresses. Delete one you no longer use.', ['n' => self::MAX_ADDRESSES])])->errorBag('address');
            }
            $clean = fn (?string $v): ?string => filled($v) ? trim((string) preg_replace('/\s+/u', ' ', $v)) : null;
            $makeDefault = $request->boolean('is_default') || $existing->where('address_id', '!=', $address->address_id)->isEmpty();
            $address->fill([
                'label' => $clean($data['label']), 'house_no' => $clean($data['house_no'] ?? null), 'street' => $clean($data['street'] ?? null),
                'place' => $clean($data['place']), 'landmark' => $clean($data['landmark'] ?? null),
                'lat' => round((float) $data['lat'], 7), 'lng' => round((float) $data['lng'], 7),
                'contact_name' => $clean($data['contact_name'] ?? null),
                'contact_phone' => PhoneNumber::normalizeInternational($data['contact_phone'] ?? null),
                'updated_by' => $request->user()->user_id,
            ]);
            if ($makeDefault) {
                ClientAddress::query()->where('client_id', $clientId)->update(['is_default' => false]);
                $address->is_default = true;
            }
            $address->save();

            return $address;
        });

        $activity->record($request->user(), 'Profile Update', 'Delivery address saved: '.$address->label);

        return redirect()->to(url()->previous() ?: route('client.profile'))->withFragment('addresses')
            ->with('success', __('Delivery address saved.'));
    }

    public function makeDefault(Request $request, int $addressId): RedirectResponse
    {
        $clientId = $this->clientId($request);
        DB::transaction(function () use ($clientId, $addressId): void {
            $address = ClientAddress::query()->where('client_id', $clientId)->lockForUpdate()->findOrFail($addressId);
            ClientAddress::query()->where('client_id', $clientId)->update(['is_default' => false]);
            $address->forceFill(['is_default' => true])->save();
        });

        return redirect()->route('client.profile')->withFragment('addresses')->with('success', __('Default delivery address changed.'));
    }

    public function destroy(Request $request, int $addressId, ActivityLogger $activity): RedirectResponse
    {
        $clientId = $this->clientId($request);
        $label = DB::transaction(function () use ($clientId, $addressId): string {
            $all = ClientAddress::query()->where('client_id', $clientId)->lockForUpdate()->get();
            $address = $all->firstWhere('address_id', $addressId) ?? abort(404);
            if ($all->count() === 1) {
                throw ValidationException::withMessages(['address' => __('Keep at least one delivery address. Add another one first.')])->errorBag('address');
            }
            $address->delete();
            if ($address->is_default) {
                $all->where('address_id', '!=', $addressId)->first()->forceFill(['is_default' => true])->save();
            }

            return $address->label;
        });
        $activity->record($request->user(), 'Profile Update', 'Delivery address deleted: '.$label);

        return redirect()->route('client.profile')->withFragment('addresses')->with('success', __('Delivery address deleted.'));
    }

    private function clientId(Request $request): int
    {
        $clientId = $request->user()->client_id;
        abort_unless($clientId, 403);

        return (int) $clientId;
    }
}

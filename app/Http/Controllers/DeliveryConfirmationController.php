<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/DeliveryConfirmationController.php
 * Feature: Delivery confirmation
 * Purpose: The client confirms they received a delivered shipment (in good condition, or with a
 *          problem they describe) and rates the delivery from 1 to 5 stars. Once only. The office
 *          and the driver are told. Saved texts stay in English, like the other notifications.
 */

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryConfirmationController extends Controller
{
    public function store(Request $request, int $deliveryId): RedirectResponse
    {
        $user = $request->user();
        $delivery = Delivery::query()->with('shipment')->findOrFail($deliveryId);
        abort_unless($user->role === 'client' && DeliveryProofController::canSee($user, $delivery), 404);

        $data = $request->validate([
            'outcome' => ['required', Rule::in(['good', 'issue'])],
            'rating' => ['required', 'integer', 'between:1,5'],
            'feedback' => [Rule::requiredIf($request->input('outcome') === 'issue'), 'nullable', 'string', 'max:500'],
        ], [
            'outcome.required' => __('Tell us if everything arrived in good condition.'),
            'rating.required' => __('Choose a rating from 1 to 5 stars.'),
            'feedback.required' => __('Describe the problem so the office can follow up.'),
        ]);

        $saved = DB::transaction(function () use ($deliveryId, $data, $user): ?Delivery {
            $locked = Delivery::query()->with('shipment')->lockForUpdate()->findOrFail($deliveryId);
            if ($locked->status !== 'delivered' || $locked->client_confirmed_at) {
                return null;
            }
            $locked->forceFill([
                'client_confirmed_at' => now(), 'client_confirmed_by' => $user->user_id,
                'client_has_issue' => $data['outcome'] === 'issue', 'client_rating' => (int) $data['rating'],
                'client_feedback' => $data['feedback'] ?? null,
            ])->save();

            return $locked;
        });

        if (! $saved) {
            return back()->with('error', __('This delivery is already confirmed.'))->withFragment('delivery');
        }

        $reference = $saved->shipment->reference_no;
        $issue = $saved->client_has_issue;
        $title = $issue ? 'Client reported a delivery problem' : 'Client confirmed the delivery';
        $message = $reference.': '.($issue ? 'received with a problem' : 'received in good condition').
            '. Rating: '.$saved->client_rating.'/5.'.($saved->client_feedback ? ' "'.$saved->client_feedback.'"' : '');
        app(ActivityLogger::class)->record($user, 'Shipment Update', $reference.' · '.$title);
        $notifications = app(NotificationService::class);
        $notifications->forShipmentRoles($saved->shipment, $user, ['admin', 'staff'], 'delivery', $title, $message);
        if ($saved->driver_user_id) {
            $notifications->forUsers([$saved->driver_user_id], $user, 'delivery', $title, $message, $saved->shipment_id);
        }

        $thanks = $issue
            ? __('Thank you. The office will contact you about the problem.')
            : __('Thank you for confirming the delivery.');
        // Confirmed from the My Deliveries card: go back there, to the tab it now belongs to.
        if ($request->input('return') === 'deliveries') {
            return redirect()->route('client.deliveries', ['tab' => 'completed'])->with('success', $thanks);
        }

        return back()->with('success', $thanks)->withFragment('delivery');
    }
}

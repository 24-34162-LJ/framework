<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/DeliveryMapController.php
 * Feature: Delivery map
 * Purpose: The live delivery map. The assigned driver's phone sends its position while the trip is
 *          on the way (or arrived); admins, the assigned staff, the client and the driver read the
 *          truck's position and the drop-off point back. The truck is shown only during the trip.
 */

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeliveryMapController extends Controller
{
    /** Statuses in which the truck's position is tracked and shown. "Arrived" is in_transit + arrived_at. */
    public const LIVE = ['in_transit'];

    /** The driver's phone reports where the truck is. */
    public function position(Request $request, int $deliveryId): Response
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $delivery = Delivery::query()->where('driver_user_id', $request->user()->user_id)
            ->whereHas('shipment', fn ($query) => $query->whereNull('archived_at'))->findOrFail($deliveryId);
        abort_unless(in_array($delivery->status, self::LIVE, true), 409);

        $delivery->forceFill([
            'last_lat' => round((float) $data['lat'], 7), 'last_lng' => round((float) $data['lng'], 7), 'last_located_at' => now(),
        ])->saveQuietly();

        return response()->noContent();
    }

    /** Where the truck and the drop-off are, for the map on the shipment pages. */
    public function feed(Request $request, int $deliveryId): JsonResponse
    {
        $delivery = Delivery::query()->with('shipment')->findOrFail($deliveryId);
        abort_unless(DeliveryProofController::canSee($request->user(), $delivery), 404);

        return response()->json(self::payload($delivery));
    }

    /** @return array<string, mixed> */
    public static function payload(Delivery $delivery): array
    {
        $live = in_array($delivery->status, self::LIVE, true) && $delivery->last_lat !== null;

        return [
            'status' => $delivery->status,
            'dest' => $delivery->dest_lat !== null ? ['lat' => (float) $delivery->dest_lat, 'lng' => (float) $delivery->dest_lng] : null,
            'truck' => $live ? [
                'lat' => (float) $delivery->last_lat, 'lng' => (float) $delivery->last_lng,
                'at' => $delivery->last_located_at?->toIso8601String(),
            ] : null,
        ];
    }

    /** Who may read the map of this delivery. */
    public static function canSee(User $user, Delivery $delivery): bool
    {
        return DeliveryProofController::canSee($user, $delivery);
    }
}

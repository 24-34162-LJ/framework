<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/DeliveryProofController.php
 * Feature: Driver role
 * Purpose: Shows the proof-of-delivery files (photos and the receiver's signature) to the people
 *          who may see the shipment: admins, its assigned staff, its client's users, and the driver
 *          assigned to the delivery. The files are kept on the private disk.
 */

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliveryProofController extends Controller
{
    public function photo(Request $request, int $eventId, int $index): StreamedResponse
    {
        $event = DeliveryEvent::query()->findOrFail($eventId);
        $delivery = Delivery::query()->with('shipment')->findOrFail($event->delivery_id);
        abort_unless($this->canSee($request->user(), $delivery), 404);
        $path = ($event->photos ?? [])[$index] ?? null;

        return $this->file($path);
    }

    public function signature(Request $request, int $deliveryId): StreamedResponse
    {
        $delivery = Delivery::query()->with('shipment')->findOrFail($deliveryId);
        abort_unless($this->canSee($request->user(), $delivery), 404);

        return $this->file($delivery->pod_signature_path);
    }

    public static function canSee(User $user, Delivery $delivery): bool
    {
        $shipment = $delivery->shipment;

        return $shipment !== null && match ($user->role) {
            'admin' => true,
            'staff' => (int) $shipment->assigned_staff_id === (int) $user->user_id,
            'client' => $user->client_id !== null && (int) $shipment->client_id === (int) $user->client_id,
            'driver' => (int) $delivery->driver_user_id === (int) $user->user_id,
            default => false,
        };
    }

    private function file(?string $path): StreamedResponse
    {
        abort_if(! $path || ! str_starts_with($path, 'delivery-proof/') || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, basename($path), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

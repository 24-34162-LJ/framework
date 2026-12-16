<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/DeliveryReceiptController.php
 * Feature: Delivery confirmation
 * Purpose: The printable delivery receipt of a delivered shipment: what was delivered, by whom, who
 *          received it (with signature), and the client's confirmation. Open to the same people who
 *          may see the proof of delivery: admins, the assigned staff, the client and the driver.
 */

namespace App\Http\Controllers;

use App\Models\Delivery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeliveryReceiptController extends Controller
{
    public function show(Request $request, int $deliveryId): View
    {
        $delivery = Delivery::query()->with(['shipment.client', 'shipment.containers', 'driver', 'events'])->findOrFail($deliveryId);
        abort_unless(DeliveryProofController::canSee($request->user(), $delivery), 404);
        abort_unless($delivery->status === 'delivered', 404);

        return view('shipments.delivery_receipt', ['delivery' => $delivery, 'shipment' => $delivery->shipment]);
    }
}

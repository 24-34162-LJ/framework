<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/ShipmentVersionController.php
 * Feature: Shipments
 * Purpose: A short code that changes when a shipment's details change, so an open page can refresh itself.
 */

namespace App\Http\Controllers;

use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShipmentVersionController extends Controller
{
    public function __invoke(Request $request, int $shipmentId): JsonResponse
    {
        $user = $request->user();
        $shipment = Shipment::query()->findOrFail($shipmentId);
        abort_if($user->role === 'client' && (int) $shipment->client_id !== (int) $user->client_id, 404);
        abort_if($user->role === 'staff' && (int) $shipment->assigned_staff_id !== (int) $user->user_id, 404);

        $rows = [$shipment->getAttributes()];
        foreach (['deliveries' => 'delivery_id', 'customs_processing' => 'customs_id', 'containers' => 'container_id',
            'shipment_documents' => 'document_id', 'shipment_status_updates' => 'update_id', 'billings' => 'billing_id'] as $table => $key) {
            $rows[] = DB::table($table)->where('shipment_id', $shipmentId)->orderBy($key)->get();
        }

        return response()->json(['version' => hash('sha256', (string) json_encode($rows, JSON_PARTIAL_OUTPUT_ON_ERROR))])
            ->header('Cache-Control', 'no-store, private');
    }
}

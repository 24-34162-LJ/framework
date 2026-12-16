<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/ShipmentVersionController.php
 * Feature: Shipments
 * Purpose: A short code that changes when a shipment's details change, so an open page can refresh itself.
 *          Polled by live_poll.js: sends an ETag and answers 304 (no body) when the page already has
 *          the current code. Every column of the shipment and its child rows is compared, so any edit
 *          counts; it stays cheap because it reads one shipment's rows (7 small indexed queries).
 */

namespace App\Http\Controllers;

use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ShipmentVersionController extends Controller
{
    public function __invoke(Request $request, int $shipmentId): JsonResponse|Response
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
        // The truck's live position changes every 30 s on a trip; the map shows it by itself,
        // so it must not count as a change that reloads the whole page.
        foreach ($rows[1] as $delivery) {
            unset($delivery->last_lat, $delivery->last_lng, $delivery->last_located_at);
        }

        $version = hash('sha256', (string) json_encode($rows, JSON_PARTIAL_OUTPUT_ON_ERROR));
        $etag = '"'.$version.'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'no-cache, private'];

        if (\App\Support\ETag::matches($request, $version)) {
            return response('', 304, $headers);
        }

        return response()->json(['version' => $version], 200, $headers);
    }
}

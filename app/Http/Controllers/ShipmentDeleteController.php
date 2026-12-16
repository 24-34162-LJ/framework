<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/ShipmentDeleteController.php
 * Feature: Shipments
 * Purpose: Admin-only "remove" of a shipment entered by mistake (duplicate, test, wrong client).
 *          Nothing is deleted: the shipment is archived with its transactions, documents and history
 *          intact, and can be restored from Admin > Archive.
 */

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Services\ActivityLogger;
use App\Support\ShipmentListUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShipmentDeleteController extends Controller
{
    public function __invoke(Request $request, int $shipmentId, ActivityLogger $activity): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $listUrl = ShipmentListUrl::for($request->user());
        $typed = trim((string) $request->input('confirm_reference', ''));
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 200);

        $result = DB::transaction(function () use ($request, $shipmentId, $typed, $reason): array {
            $shipment = Shipment::query()->lockForUpdate()->find($shipmentId);
            if (! $shipment) {
                return ['error' => __('Shipment not found.')];
            }
            if ($shipment->archived_at) {
                return ['error' => $shipment->reference_no.' is already archived.'];
            }
            if ($typed !== (string) $shipment->reference_no) {
                return ['error' => __('Type the shipment reference exactly to confirm.')];
            }

            $shipment->archived_at = now();
            $shipment->archived_by = $request->user()->user_id;
            $shipment->archive_reason = $reason !== '' ? $reason : 'Removed by administrator';
            $shipment->save();

            return ['reference' => (string) $shipment->reference_no];
        }, 3);

        if (isset($result['error'])) {
            return redirect()->to($listUrl)->with('error', $result['error']);
        }
        $activity->record($request->user(), 'Shipment Update', 'Shipment '.$result['reference'].' removed (archived)'.($reason !== '' ? ': '.$reason : ''));

        return redirect()->to($listUrl)->with('success', __('Shipment :reference was moved to the archive.', ['reference' => $result['reference']]));
    }
}

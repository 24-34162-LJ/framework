<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/ShipmentDetailsController.php
 * Feature: Shipments
 * Purpose: Shipment details page for staff/admin: reassign staff, save customs processing and delivery
 *          details.
 */

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CustomsProcessing;
use App\Models\Delivery;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShipmentDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShipmentDetailsController extends Controller
{
    public function show(Request $request, int $shipmentId, ShipmentDocumentService $documentService): View
    {
        $shipment = Shipment::query()->with([
            'client', 'assignedStaff', 'stage', 'containers',
            'statusUpdates.stageDefinition', 'statusUpdates.updatedBy',
            'customsProcessingRecords.updatedBy', 'documents.uploadedBy', 'documents.reviewedBy',
        ])->findOrFail($shipmentId);
        if ($request->user()->role === 'staff'
            && (int) $shipment->assigned_staff_id !== (int) $request->user()->user_id) {
            abort(404);
        }

        $shipment->setRelation('customsProcessingRecords', $shipment->customsProcessingRecords
            ->sortByDesc(fn ($record): string => ($record->updated_at?->format('Y-m-d H:i:s') ?? '').'-'.$record->customs_id)->values());
        $delivery = Delivery::query()->where('shipment_id', $shipment->shipment_id)->orderByDesc('delivery_id')->first();
        $documents = $shipment->documents->map(function ($document) use ($documentService): object {
            $path = $documentService->readablePath($document);
            $document->available = $path !== null;
            $document->file_size = $path ? filesize($path) : null;

            return $document;
        });
        $documentChecklist = app(\App\Services\ShipmentDocumentService::class)->checklist($documents->filter(fn ($document): bool => $document->available));
        // Older versions (replaced files) are shown separately as history.
        $documentHistory = $documents->filter(fn ($document): bool => $document->superseded_at !== null)->values();
        $documents = $documents->filter(fn ($document): bool => $document->superseded_at === null)->values();
        $documentRequests = \App\Models\DocumentRequest::query()->with('requestedBy')->where('shipment_id', $shipment->shipment_id)
            ->where('status', 'open')->orderBy('due_date')->get();
        $pendingReviewCount = $documents->where('review_status', \App\Models\ShipmentDocument::REVIEW_PENDING)->count();
        $stageService = app(\App\Services\ShipmentStageService::class);
        $progress = $stageService->progress($shipment);
        $statusLabel = $shipment->current_status === 'Trucking' ? 'Trucking' : ($shipment->stage?->stage_group ?? $shipment->current_status);
        $statusClass = $stageService->groupClass((string) ($shipment->stage?->stage_group ?? ''));
        $modeLabels = [
            'movement' => $shipment->mode === 'land' ? 'Truck Plate' : ($shipment->mode === 'air' ? 'Airline / Flight' : 'Vessel / Voyage'),
            'document' => $shipment->mode === 'land' ? 'Waybill No.' : ($shipment->mode === 'air' ? 'AWB No.' : 'B/L No.'),
            'origin' => $shipment->mode === 'air' ? 'Airport of Departure' : ($shipment->mode === 'land' ? 'Origin' : 'Port of Loading'),
            'destination' => $shipment->mode === 'air' ? 'Airport of Arrival' : ($shipment->mode === 'land' ? 'Destination' : 'Port of Discharge'),
        ];
        $latestAudit = ActivityLog::query()->where('description', 'like', '%'.$shipment->reference_no.'%')
            ->orderByDesc('created_at')->orderByDesc('activity_id')->limit(4)->get();
        $staffList = $request->user()->role === 'admin'
            ? User::query()->where('role', 'staff')->where('status', 'active')->orderBy('full_name')
                ->withCount(['assignedShipments as open_shipments' => fn ($query) => $query
                    ->whereRaw("LOWER(TRIM(current_status)) NOT IN ('delivered', 'cancelled')")])
                ->get(['user_id', 'full_name'])
            : collect();
        $isArchived = $shipment->archived_at !== null;
        $isShipmentClosed = (bool) $shipment->stage?->is_closed;
        $statusModalState = $stageService->modalState($shipment, $request->user()->role);
        $consistencyChecks = app(\App\Services\ShipmentConsistencyService::class)->checks($shipment);
        $unbilledDuties = $request->user()->role === 'admin' || (int) $shipment->assigned_staff_id === (int) $request->user()->user_id
            ? app(\App\Services\ShipmentConsistencyService::class)->unbilledDuties($shipment) : null;
        $canChangeDetails = $shipment->officeChangeBlockedFor($request->user()) === null;
        $canReassign = $request->user()->role === 'admin' && $shipment->isOpen();

        return view('shipments.show', compact(
            'shipment', 'delivery', 'documents', 'documentChecklist', 'progress', 'statusLabel', 'statusClass',
            'modeLabels', 'latestAudit', 'isArchived', 'isShipmentClosed', 'staffList', 'statusModalState',
            'documentHistory', 'documentRequests', 'pendingReviewCount', 'canChangeDetails', 'canReassign', 'consistencyChecks', 'unbilledDuties', 
        ));
    }

    public function reassign(Request $request, int $shipmentId): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['staff_id' => ['required', 'integer', Rule::exists('users', 'user_id')->where(fn ($query) => $query->where('role', 'staff')->where('status', 'active'))]]);
        $shipment = Shipment::query()->with('assignedStaff')->findOrFail($shipmentId);
        $staff = User::query()->where('user_id', $data['staff_id'])->where('role', 'staff')->where('status', 'active')->firstOrFail();
        $oldStaffName = $shipment->assignedStaff?->full_name ?? 'Unassigned';

        $error = DB::transaction(function () use ($shipment, $staff, $oldStaffName, $request): ?string {
            $locked = Shipment::query()->lockForUpdate()->findOrFail($shipment->shipment_id);
            if (! $locked->isOpen()) {
                return $locked->reference_no.' is closed or archived, so its staff assignment can no longer change.';
            }
            if ((int) $locked->assigned_staff_id === (int) $staff->user_id) {
                return $locked->reference_no.' is already assigned to '.$staff->full_name.'.';
            }
            $locked->assigned_staff_id = $staff->user_id;
            $locked->save();
            $description = $locked->reference_no.' reassigned from '.$oldStaffName.' to '.$staff->full_name;
            app(\App\Services\ActivityLogger::class)->record($request->user(), 'Shipment Update', $description);
            app(\App\Services\NotificationService::class)->forShipment($locked, $request->user(), 'assignment', 'Shipment reassigned', $locked->reference_no.' was assigned to '.$staff->full_name.'.');

            return null;
        }, 3);

        if ($error !== null) {
            return redirect()->route('shipments.show', $shipmentId)->with('error', $error);
        }

        return redirect()->route('shipments.show', $shipmentId)->with('success', __('Shipment reassigned to :full_name.', ['full_name' => $staff->full_name]));
    }

    public function saveCustoms(Request $request, int $shipmentId): RedirectResponse
    {
        $shipment = $this->accessibleShipment($request, $shipmentId);
        if ($blocked = $shipment->officeChangeBlockedFor($request->user())) {
            return redirect()->route('shipments.show', $shipmentId)->withFragment('customs')->with('error', $blocked);
        }
        if ($request->input('declaration_type') === '__other__') {
            $request->merge(['declaration_type' => trim((string) $request->input('declaration_type_custom', ''))]);
        }
        $data = $request->validate([
            'customs_id' => ['nullable', 'integer'], 'entry_no' => ['nullable', 'string', 'max:50'],
            'declaration_type' => ['required', 'string', 'max:40'], 'lodgement_date' => ['nullable', 'date_format:Y-m-d'],
            'customs_value' => ['required', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/'],
            'duties_taxes_amount' => ['nullable', 'regex:/^\d{1,13}(?:\.\d{1,2})?$/'],
            'duties_paid_date' => ['nullable', 'date_format:Y-m-d'],
            'assessment_status' => ['required', Rule::in(['pending', 'assessed', 'paid'])],
            'examination_lane' => ['nullable', Rule::in(['green', 'yellow', 'orange', 'red'])],
            'clearance_date' => ['nullable', 'date_format:Y-m-d'], 'customs_remarks' => ['nullable', 'string', 'max:5000'],
        ]);
        if ((float) $data['customs_value'] <= 0 || (isset($data['duties_taxes_amount']) && $data['duties_taxes_amount'] !== '' && (float) $data['duties_taxes_amount'] <= 0)) {
            return back()->withInput()->withErrors(['customs_value' => __('Enter customs and duties amounts greater than zero.')])->withFragment('customs');
        }
        if ($data['assessment_status'] === 'paid' && empty($data['duties_paid_date'])) {
            return back()->withInput()->withErrors(['duties_paid_date' => __('Enter the date the duties were paid.')])->withFragment('customs');
        }
        foreach (['lodgement_date' => 'Lodgement date', 'duties_paid_date' => 'Duties paid date', 'clearance_date' => 'Clearance date'] as $field => $label) {
            if (! empty($data[$field]) && $data[$field] > now()->toDateString()) {
                return back()->withInput()->withErrors([$field => $label.' cannot be in the future.'])->withFragment('customs');
            }
        }
        if (! empty($data['clearance_date']) && empty($data['examination_lane'])) {
            return back()->withInput()->withErrors(['examination_lane' => __('Set the examination lane before entering a clearance date.')])->withFragment('customs');
        }
        if (! empty($data['duties_paid_date']) && $data['assessment_status'] !== 'paid') {
            return back()->withInput()->withErrors(['assessment_status' => 'A duties paid date is set, so set Assessment Status to Paid.'])->withFragment('customs');
        }
        if (! empty($data['clearance_date']) && $data['assessment_status'] !== 'paid') {
            return back()->withInput()->withErrors(['clearance_date' => __('Clearance comes after the duties are paid: set Assessment Status to Paid with a Duties Paid Date.')])->withFragment('customs');
        }
        if (! empty($data['lodgement_date']) && ! empty($data['duties_paid_date']) && $data['duties_paid_date'] < $data['lodgement_date']) {
            return back()->withInput()->withErrors(['duties_paid_date' => __('Duties paid date cannot precede the lodgement date.')])->withFragment('customs');
        }
        if (! empty($data['lodgement_date']) && ! empty($data['clearance_date']) && $data['clearance_date'] < $data['lodgement_date']) {
            return back()->withInput()->withErrors(['clearance_date' => __('Clearance date cannot precede the lodgement date.')])->withFragment('customs');
        }
        if (! empty($data['duties_paid_date']) && ! empty($data['clearance_date']) && $data['clearance_date'] < $data['duties_paid_date']) {
            return back()->withInput()->withErrors(['clearance_date' => __('Clearance date cannot precede the duties paid date.')])->withFragment('customs');
        }
        // Save the entry and move the shipment forward to the stage these details support, together.
        [$record, $movedTo, $stopNote] = DB::transaction(function () use ($request, $shipmentId, $data): array {
            $locked = Shipment::query()->lockForUpdate()->findOrFail($shipmentId);
            $record = isset($data['customs_id']) && $data['customs_id'] !== ''
                ? CustomsProcessing::query()->where('shipment_id', $shipmentId)->findOrFail($data['customs_id'])
                : new CustomsProcessing(['shipment_id' => $shipmentId]);
            $record->fill(collect($data)->except('customs_id')->all());
            $record->updated_by = $request->user()->user_id;
            $record->save();
            $verb = $record->wasRecentlyCreated ? 'customs entry added' : 'customs details updated';
            app(\App\Services\ActivityLogger::class)->record($request->user(), 'Shipment Update', $locked->reference_no.' '.$verb);
            app(\App\Services\NotificationService::class)->forShipment($locked, $request->user(), 'customs', 'Customs details updated', $locked->reference_no.' customs processing details were saved.');
            [$movedTo, $stopNote] = app(\App\Services\ShipmentStageService::class)->syncFromCustoms($locked, $request->user());

            return [$record, $movedTo, $stopNote];
        }, 3);
        $message = ($record->wasRecentlyCreated ? 'Customs entry added.' : 'Customs details saved.')
            .($movedTo ? ' Shipment status is now '.$movedTo.'.' : '').($stopNote ? ' '.$stopNote : '');

        // If assessed duties are not billed yet, the shipment page shows a "Create duties bill" reminder.
        return redirect()->route('shipments.show', $shipmentId)->withFragment('customs')->with('success', $message);
    }

    public function saveDelivery(Request $request, int $shipmentId): RedirectResponse
    {
        $shipment = $this->accessibleShipment($request, $shipmentId);
        if ($blocked = $shipment->officeChangeBlockedFor($request->user())) {
            return redirect()->route('shipments.show', $shipmentId)->withFragment('delivery')->with('error', $blocked);
        }
        $data = $request->validate([
            'delivery_id' => ['nullable', 'integer'], 'trucker' => ['nullable', 'string', 'max:100'],
            'driver_name' => ['nullable', 'string', 'max:100'],
            'driver_user_id' => ['nullable', 'integer', Rule::exists('users', 'user_id')->where('role', 'driver')->where('status', 'active')],
            'plate_no' => ['nullable', 'string', 'max:20', new \App\Rules\PhPlateNumber],
            'delivery_house_no' => ['nullable', 'string', 'max:50'], 'delivery_street' => ['nullable', 'string', 'max:100'],
            'delivery_address' => ['nullable', 'string', 'max:255'], 'contact_name' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['nullable', 'string', 'max:30'], 'scheduled_date' => ['nullable', 'date_format:Y-m-d'],
            'scheduled_time' => ['nullable', 'date_format:H:i'], 'delivered_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['scheduled', 'in_transit', 'delivered', 'cancelled'])],
            'scheduled_time_end' => ['nullable', 'date_format:H:i'],
            'driver_notes' => ['nullable', 'string', 'max:300'],
            'client_address_id' => ['nullable', 'integer', Rule::exists('client_addresses', 'address_id')->where('client_id', (int) $shipment->client_id)],
            'container_ids' => ['nullable', 'array'],
            'container_ids.*' => ['integer', Rule::exists('containers', 'container_id')->where('shipment_id', $shipmentId)],
        ], [
            'scheduled_date.date_format' => __('Enter a valid delivery date.'),
        ]);
        if (! empty($data['scheduled_time_end']) && (empty($data['scheduled_time']) || $data['scheduled_time_end'] <= $data['scheduled_time'])) {
            return back()->withInput()->withErrors(['scheduled_time_end' => __('The arrival window must end after it starts.')])->withFragment('delivery');
        }
        // A driver with the app records On the way and Delivered (with proof). Only an administrator
        // sets those by hand for an app driver; deliveries without an app driver are updated by the office.
        if (! empty($data['driver_user_id']) && in_array($data['status'], ['in_transit', 'delivered'], true)
            && $request->user()->role !== 'admin') {
            $current = isset($data['delivery_id']) && $data['delivery_id'] !== ''
                ? Delivery::query()->where('shipment_id', $shipmentId)->whereKey($data['delivery_id'])->value('status') : null;
            if ($current !== $data['status']) {
                return back()->withInput()->withErrors(['status' => __('The driver sets In transit and Delivered from the driver app. Ask an administrator to correct it.')])->withFragment('delivery');
            }
        }
        if ($data['status'] === 'scheduled' && empty($data['scheduled_date'])) {
            return back()->withInput()->withErrors(['scheduled_date' => __('Pickup schedule date is required when delivery is scheduled.')])->withFragment('delivery');
        }
        if ($data['status'] === 'delivered' && empty($data['delivered_date'])) {
            return back()->withInput()->withErrors(['delivered_date' => __('Delivered date is required when status is Delivered.')])->withFragment('delivery');
        }
        // Delivery dates must be possible: not in the future, not before the shipment, in order.
        $today = now()->toDateString();
        $created = $shipment->created_at?->format('Y-m-d');
        $arrived = $shipment->actual_arrival_date?->format('Y-m-d');
        $dateError = match (true) {
            ! empty($data['delivered_date']) && $data['status'] !== 'delivered' => ['delivered_date', 'A delivered date only goes with status Delivered. Clear it, or set the status to Delivered.'],
            ! empty($data['delivered_date']) && $data['delivered_date'] > $today => ['delivered_date', 'Delivered date cannot be in the future.'],
            ! empty($data['delivered_date']) && $arrived && $data['delivered_date'] < $arrived => ['delivered_date', 'Delivered date cannot be before the Actual Arrival ('.\Carbon\Carbon::parse($arrived)->format('M d, Y').').'],
            ! empty($data['scheduled_date']) && $created && $data['scheduled_date'] < $created => ['scheduled_date', 'Pickup cannot be scheduled before the shipment was created ('.\Carbon\Carbon::parse($created)->format('M d, Y').').'],
            ! empty($data['scheduled_date']) && ! empty($data['delivered_date']) && $data['delivered_date'] < $data['scheduled_date'] => ['delivered_date', 'Delivered date cannot be before the pickup schedule.'],
            default => null,
        };
        if ($dateError) {
            return back()->withInput()->withErrors([$dateError[0] => $dateError[1]])->withFragment('delivery');
        }
        // House no. and street are typed separately and saved in front of the barangay or town.
        $place = trim((string) ($data['delivery_address'] ?? ''));
        $houseStreet = array_filter(array_map(fn (string $key): string => trim((string) ($data[$key] ?? ''), ' ,'),
            ['delivery_house_no', 'delivery_street']), fn (string $part): bool => $part !== '');
        if ($houseStreet !== [] && $place === '') {
            return back()->withInput()->withErrors(['delivery_address' => __('Enter the barangay or town for the house no. and street.')])->withFragment('delivery');
        }
        $address = implode(', ', [...$houseStreet, $place]);
        if (mb_strlen($address) > 255) {
            return back()->withInput()->withErrors(['delivery_address' => __('The complete delivery address must be 255 characters or fewer.')])->withFragment('delivery');
        }
        $data['delivery_address'] = $address;
        $contactName = trim((string) ($data['contact_name'] ?? ''));
        $contactPhone = trim((string) ($data['contact_phone'] ?? ''));
        $receivingContact = implode(' · ', array_filter([$contactName, $contactPhone], fn (string $part): bool => $part !== ''));
        if (mb_strlen($receivingContact) > 150) {
            return back()->withInput()->withErrors(['contact_name' => __('Combined receiving contact details must be 150 characters or fewer.')])->withFragment('delivery');
        }
        $driver = ! empty($data['driver_user_id']) ? \App\Models\User::query()->find($data['driver_user_id']) : null;
        [$movedTo, $blocked, $followed] = DB::transaction(function () use ($request, $shipmentId, $data, $receivingContact, $driver): array {
            $shipment = Shipment::query()->lockForUpdate()->findOrFail($shipmentId);
            $delivery = isset($data['delivery_id']) && $data['delivery_id'] !== ''
                ? Delivery::query()->where('shipment_id', $shipmentId)->lockForUpdate()->findOrFail($data['delivery_id'])
                : new Delivery(['shipment_id' => $shipmentId]);
            // A delivered delivery carries the proof of delivery and the client's confirmation: only an
            // administrator may change its status, as a correction.
            if ($delivery->exists && $delivery->status === 'delivered' && $data['status'] !== 'delivered' && $request->user()->role !== 'admin') {
                throw \Illuminate\Validation\ValidationException::withMessages(['status' => __('This delivery is already delivered. Only an administrator can change its status.')]);
            }
            // After a failed attempt the shipment is still at Trucking, but the office must be able to plan
            // the next attempt as Scheduled; saving it here also lets the driver start again.
            $replan = $delivery->exists && $delivery->awaitingReplan();
            // The shipment is already on the truck, so its delivery cannot be only scheduled.
            $followed = ! $replan && $shipment->current_status === 'Trucking' && $data['status'] === 'scheduled';
            if ($followed) {
                $data['status'] = 'in_transit';
            }
            $delivery->fill([
                // Blank fields take the assigned driver's own account details.
                'trucker' => ($data['trucker'] ?? null) ?: ($driver?->trucking_company), 'driver_name' => ($data['driver_name'] ?? null) ?: ($driver?->full_name),
                'driver_user_id' => $driver?->user_id,
                'plate_no' => filled($data['plate_no'] ?? null) ? \App\Support\PlateNumber::normalize($data['plate_no']) : ($driver?->plate_no),
                'delivery_address' => $data['delivery_address'] ?: null, 'receiving_contact' => $receivingContact ?: null,
                'scheduled_date' => $data['scheduled_date'] ?: null, 'scheduled_time' => $data['scheduled_time'] ?: null,
                'delivered_date' => $data['delivered_date'] ?: null, 'status' => $data['status'],
                'scheduled_time_end' => ($data['scheduled_time'] ?? null) ? (($data['scheduled_time_end'] ?? null) ?: null) : null,
                'driver_notes' => filled($data['driver_notes'] ?? null) ? trim($data['driver_notes']) : null,
                'container_ids' => ! empty($data['container_ids']) ? array_values(array_unique(array_map('intval', $data['container_ids']))) : null,
                'client_address_id' => ! empty($data['client_address_id']) ? (int) $data['client_address_id'] : null,
            ]);
            // A saved client address carries its own map pin: it is the drop-off point, so the
            // address is not looked up from the words (DeliveryGeocoder skips a matching address).
            if ($delivery->client_address_id && ($saved = \App\Models\ClientAddress::query()->find($delivery->client_address_id))) {
                $delivery->forceFill(['dest_lat' => $saved->lat, 'dest_lng' => $saved->lng,
                    'geocoded_address' => $delivery->delivery_address, 'geocoded_at' => now()]);
            }
            $newDriver = $driver && $delivery->isDirty('driver_user_id');
            $oldDriverId = $delivery->exists && $delivery->isDirty('driver_user_id') ? $delivery->getOriginal('driver_user_id') : null;
            if ($delivery->exists && $delivery->isDirty('driver_user_id')) {
                // Another driver takes over: the old driver's trip times, late notice and truck position go.
                $delivery->forceFill(['started_at' => null, 'arrived_at' => null, 'eta_at' => null,
                    'last_lat' => null, 'last_lng' => null, 'last_located_at' => null]);
            }
            if ($delivery->exists && $delivery->getOriginal('status') === 'delivered' && $data['status'] !== 'delivered') {
                // Admin correction: the delivery is no longer delivered, so its proof and the client's
                // confirmation no longer apply. The proof stays in the delivery history (events).
                $delivery->forceFill(['delivered_at' => null, 'received_by' => null, 'pod_signature_path' => null,
                    'pod_lat' => null, 'pod_lng' => null, 'pod_remarks' => null, 'client_confirmed_at' => null,
                    'client_confirmed_by' => null, 'client_has_issue' => false, 'client_rating' => null, 'client_feedback' => null]);
            }
            // The client hears about changes they care about, not every small office edit.
            $clientRelevant = ! $delivery->exists || $delivery->isDirty(['status', 'scheduled_date', 'scheduled_time', 'scheduled_time_end', 'delivery_address', 'driver_user_id', 'plate_no']);
            $delivery->save();
            if ($replan) {
                \App\Models\DeliveryEvent::query()->create([
                    'delivery_id' => $delivery->delivery_id, 'shipment_id' => $shipmentId, 'user_id' => $request->user()->user_id,
                    'type' => 'rescheduled', 'created_at' => now(),
                ]);
                if ($delivery->driver_user_id && ! $newDriver) {
                    app(\App\Services\NotificationService::class)->forUsers([(int) $delivery->driver_user_id], $request->user(), 'delivery', 'New attempt planned',
                        $shipment->reference_no.' is ready for another attempt'.($delivery->scheduled_date ? ' on '.$delivery->scheduled_date->format('M d, Y') : '').'.', $shipment->shipment_id);
                }
            }
            if ($oldDriverId) {
                // The delivery leaves the old driver's list; tell them so it doesn't just disappear.
                app(\App\Services\NotificationService::class)->forUsers([(int) $oldDriverId], $request->user(), 'delivery', 'Delivery removed',
                    $shipment->reference_no.' is no longer assigned to you.', $shipment->shipment_id);
            }
            if ($newDriver) {
                // The driver sees it in My Deliveries; this tells them a delivery was assigned.
                app(\App\Services\NotificationService::class)->forUsers([$driver->user_id], $request->user(), 'delivery', 'New delivery assigned',
                    $shipment->reference_no.' was assigned to you'.($delivery->scheduled_date ? ' for '.$delivery->scheduled_date->format('M d, Y') : '').'.', $shipment->shipment_id);
            }
            $verb = $delivery->wasRecentlyCreated ? 'delivery details scheduled' : 'delivery details updated';
            app(\App\Services\ActivityLogger::class)->record($request->user(), 'Shipment Update', $shipment->reference_no.' '.$verb);
            if ($clientRelevant) {
                app(\App\Services\NotificationService::class)->forShipment($shipment, $request->user(), 'delivery', 'Delivery details updated', $shipment->reference_no.' delivery details were saved.');
            }

            // Delivery In Transit / Delivered also moves the shipment status forward, under the same
            // rules as Update Status (customs release, arrival, payment). Never backwards, never cancels.
            $stages = app(\App\Services\ShipmentStageService::class);
            $blocked = $stages->deliveryBlocker($shipment, $data['status']);

            return [$blocked ? null : $stages->syncFromDelivery($shipment, $data['status'], $request->user()), $blocked, $followed];
        }, 3);

        $message = 'Delivery details saved.'.($movedTo ? ' Shipment status is now '.$movedTo.'.' : '')
            .($followed ? ' Delivery status set to In transit because the shipment is at Trucking.' : '');
        $redirect = redirect()->route('shipments.show', $shipmentId)->withFragment('delivery')->with('success', $message);

        return $blocked ? $redirect->with('error', $blocked) : $redirect;
    }

    private function accessibleShipment(Request $request, int $shipmentId): Shipment
    {
        $shipment = Shipment::query()->findOrFail($shipmentId);
        if ($request->user()->role === 'staff'
            && (int) $shipment->assigned_staff_id !== (int) $request->user()->user_id) {
            abort(404);
        }

        return $shipment;
    }

}

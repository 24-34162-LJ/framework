<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/DriverDeliveryController.php
 * Feature: Driver role
 * Purpose: The driver's pages: the list of deliveries assigned to them, one delivery, and the steps
 *          they record (start, arrived, delivered with proof, failed attempt). Every step updates the
 *          shipment's delivery record, moves the shipment stage under the same rules as Update Status
 *          (ShipmentStageService), writes the activity log, and notifies the office and the client.
 */

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryEvent;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use App\Services\ShipmentStageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DriverDeliveryController extends Controller
{
    private const PHOTO_RULES = ['file', 'mimes:jpg,jpeg,png,webp', 'max:8192'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['today', 'upcoming', 'done'], true) ? $request->query('tab') : 'today';
        $today = now()->toDateString();
        $base = Delivery::query()
            ->with(['shipment.client', 'shipment.containers'])
            ->where('driver_user_id', $request->user()->user_id)
            ->whereHas('shipment', fn ($query) => $query->whereNull('archived_at'));

        $todayQuery = fn ($query) => $query->where(fn ($q) => $q->where('status', 'in_transit')
            ->orWhere(fn ($s) => $s->where('status', 'scheduled')->where(fn ($d) => $d->whereNull('scheduled_date')->orWhere('scheduled_date', '<=', $today)))
            ->orWhere(fn ($s) => $s->where('status', 'delivered')->where('delivered_date', $today)));
        $deliveries = (clone $base)->when($tab === 'today', $todayQuery)
            ->when($tab === 'upcoming', fn ($query) => $query->where('status', 'scheduled')->where('scheduled_date', '>', $today))
            ->when($tab === 'done', fn ($query) => $query->whereIn('status', ['delivered', 'cancelled'])->where(fn ($q) => $q->whereNull('delivered_date')->orWhere('delivered_date', '>=', now()->subDays(30)->toDateString())))
            ->get()
            // On the way first, then by schedule; finished ones last (newest first in Done)
            ->sortBy(fn (Delivery $d) => [match ($d->status) { 'in_transit' => 0, 'scheduled' => 1, default => 2 },
                $tab === 'done' ? -($d->delivered_at?->timestamp ?? 0) : ($d->scheduled_date?->format('Ymd').($d->scheduled_time ?? '')) ?? '99999999'])
            ->values();

        $counts = [
            'today' => (clone $base)->where($todayQuery)->whereIn('status', ['scheduled', 'in_transit'])->count(),
            'delivered' => (clone $base)->where('status', 'delivered')->where('delivered_date', $today)->count(),
            'failed' => DeliveryEvent::query()->where('user_id', $request->user()->user_id)->where('type', 'failed')
                ->where('created_at', '>=', now()->startOfDay())->count(),
        ];

        return view('driver.index', compact('deliveries', 'tab', 'counts'));
    }

    public function show(Request $request, int $deliveryId): View
    {
        $delivery = $this->ownDelivery($request, $deliveryId);
        $delivery->load(['shipment.client', 'shipment.containers', 'shipment.assignedStaff', 'events']);

        $blocker = null;
        if ($delivery->status === 'scheduled') {
            $blocker = $delivery->awaitingReplan()
                ? __('The last attempt failed. Wait for the office to plan the next attempt.')
                : app(ShipmentStageService::class)->deliveryBlocker($delivery->shipment, 'in_transit');
        }

        return view('driver.show', ['delivery' => $delivery, 'shipment' => $delivery->shipment, 'blocker' => $blocker]);
    }

    public function proofForm(Request $request, int $deliveryId): View|RedirectResponse
    {
        $delivery = $this->ownDelivery($request, $deliveryId);
        if ($delivery->status !== 'in_transit') {
            return redirect()->route('driver.show', $deliveryId);
        }
        $delivery->load('shipment.containers');

        return view('driver.proof', ['delivery' => $delivery, 'shipment' => $delivery->shipment]);
    }

    public function failForm(Request $request, int $deliveryId): View|RedirectResponse
    {
        $delivery = $this->ownDelivery($request, $deliveryId);
        if (! in_array($delivery->status, ['scheduled', 'in_transit'], true)) {
            return redirect()->route('driver.show', $deliveryId);
        }

        return view('driver.fail', ['delivery' => $delivery, 'shipment' => $delivery->shipment->load('client')]);
    }

    /** Start the trip: delivery In transit, shipment Trucking (if customs, arrival and bills allow it). */
    public function start(Request $request, int $deliveryId): RedirectResponse
    {
        $this->ownDelivery($request, $deliveryId);
        $gps = $this->gps($request);
        $result = DB::transaction(function () use ($request, $deliveryId, $gps): array {
            [$delivery, $shipment] = $this->lockDelivery($request, $deliveryId);
            if ($delivery->status !== 'scheduled') {
                return ['error' => __('This delivery has already started.')];
            }
            if ($delivery->awaitingReplan()) {
                return ['error' => __('The last attempt failed. Wait for the office to plan the next attempt.')];
            }
            if ($delivery->scheduled_date && $delivery->scheduled_date->isAfter(today())) {
                return ['error' => __('This delivery is scheduled for :date. Ask the office to move the date if you are leaving early.',
                    ['date' => $delivery->scheduled_date->translatedFormat('M j, Y')])];
            }
            $stages = app(ShipmentStageService::class);
            if ($blocked = $stages->deliveryBlocker($shipment, 'in_transit')) {
                return ['error' => __('This delivery cannot start yet. Ask the office to check the shipment.').' ('.$blocked.')'];
            }
            $delivery->forceFill(['status' => 'in_transit', 'started_at' => now(), 'arrived_at' => null])->save();
            $this->event($delivery, $request->user(), 'started', $gps);
            $stages->syncFromDelivery($shipment, 'in_transit', $request->user());
            $this->announce($request->user(), $shipment, 'Out for delivery',
                $shipment->reference_no.' is on the way to the delivery address.'.$this->truckLine($delivery, $request->user()));

            return [];
        }, 3);

        return $this->back($deliveryId, $result, __('Trip started. The client can now see the delivery is on the way.'));
    }

    public function arrive(Request $request, int $deliveryId): RedirectResponse
    {
        $this->ownDelivery($request, $deliveryId);
        $gps = $this->gps($request);
        $result = DB::transaction(function () use ($request, $deliveryId, $gps): array {
            [$delivery, $shipment] = $this->lockDelivery($request, $deliveryId);
            if ($delivery->status !== 'in_transit') {
                return ['error' => __('Start the trip first.')];
            }
            if (! $delivery->arrived_at) {
                $delivery->forceFill(['arrived_at' => now()])->save();
                $this->event($delivery, $request->user(), 'arrived', $gps);
                $this->announce($request->user(), $shipment, 'Driver arrived',
                    'The driver has arrived at the delivery address of '.$shipment->reference_no.'.');
            }

            return [];
        }, 3);

        return $this->back($deliveryId, $result, __('Arrival recorded. Take the proof of delivery when the cargo is unloaded.'));
    }

    /** Running late: the driver gives a reason and a new arrival time; the office and client are told. */
    public function delay(Request $request, int $deliveryId): RedirectResponse
    {
        $this->ownDelivery($request, $deliveryId);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(DeliveryEvent::DELAY_REASONS))],
            'eta' => ['required', 'date_format:H:i'],
            'note' => [Rule::requiredIf($request->input('reason') === 'other'), 'nullable', 'string', 'max:300'],
        ], [
            'reason.required' => __('Choose why you are late.'),
            'eta.required' => __('Enter the new arrival time.'),
            'note.required' => __('Describe what happened.'),
        ]);
        // A time earlier than now means after midnight.
        $eta = now()->setTimeFromTimeString($data['eta']);
        if ($eta->lt(now())) {
            $eta->addDay();
        }
        $gps = $this->gps($request);
        $result = DB::transaction(function () use ($request, $deliveryId, $data, $gps, $eta): array {
            [$delivery, $shipment] = $this->lockDelivery($request, $deliveryId);
            if ($delivery->status !== 'in_transit' || $delivery->arrived_at) {
                return ['error' => __('You can report a delay only while on the way.')];
            }
            $delivery->forceFill(['eta_at' => $eta])->save();
            $this->event($delivery, $request->user(), 'delayed', $gps, $data['reason'], $data['note'] ?? null);
            $reason = DeliveryEvent::DELAY_REASONS[$data['reason']];
            $this->announce($request->user(), $shipment, 'Delivery running late',
                $shipment->reference_no.': '.$reason.'.'.(! empty($data['note']) ? ' '.$data['note'] : '').' New arrival time: about '.$eta->format('g:i A').'.');

            return [];
        }, 3);

        return $this->back($deliveryId, $result, __('Delay sent. The office and the client now see your new arrival time.'));
    }

    /** Proof of delivery: photos, receiver, signature, GPS. Delivery Delivered, shipment Delivered (if allowed). */
    public function deliver(Request $request, int $deliveryId): RedirectResponse
    {
        $this->ownDelivery($request, $deliveryId);
        $data = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:6'],
            'photos.*' => self::PHOTO_RULES,
            'received_by' => ['required', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:700000', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'seals_intact' => ['nullable', 'boolean'],
        ], [
            'photos.required' => __('Add at least one photo of the delivered cargo.'),
            'signature.required' => __('Ask the receiver to sign.'),
            'signature.regex' => __('Ask the receiver to sign.'),
        ]);
        $gps = $this->gps($request);
        $signature = base64_decode(substr($data['signature'], strlen('data:image/png;base64,')), true);
        if ($signature === false || strlen($signature) < 100 || ! str_starts_with($signature, "\x89PNG")) {
            return back()->withInput()->withErrors(['signature' => __('Ask the receiver to sign.')]);
        }

        // Files are saved once, before the transaction (which may retry), and removed if it does not commit.
        $folder = $this->proofFolder($request, $deliveryId);
        $photos = $this->storePhotos($request->file('photos', []), $folder, 'pod');
        $signaturePath = $folder.'/signature_'.now()->format('Ymd-His').'_'.bin2hex(random_bytes(4)).'.png';
        Storage::disk('local')->put($signaturePath, $signature);

        $result = $this->withFiles([...$photos, $signaturePath], fn (): array => DB::transaction(function () use ($request, $deliveryId, $data, $gps, $photos, $signaturePath): array {
            [$delivery, $shipment] = $this->lockDelivery($request, $deliveryId);
            if ($delivery->status !== 'in_transit') {
                return ['error' => __('Start the trip first.')];
            }

            $remarks = trim(($data['remarks'] ?? '').(! ($data['seals_intact'] ?? false) ? ' '.'[Seals not confirmed intact]' : ''));
            $delivery->forceFill([
                'status' => 'delivered', 'delivered_date' => now()->toDateString(), 'delivered_at' => now(),
                'arrived_at' => $delivery->arrived_at ?? now(), 'received_by' => trim($data['received_by']),
                'pod_signature_path' => $signaturePath, 'pod_lat' => $gps['lat'], 'pod_lng' => $gps['lng'],
                'pod_remarks' => $remarks !== '' ? mb_substr($remarks, 0, 500) : null,
            ])->save();
            $this->event($delivery, $request->user(), 'delivered', $gps, null, $remarks ?: null, $photos);

            $stages = app(ShipmentStageService::class);
            $blocked = $stages->deliveryBlocker($shipment, 'delivered');
            $stages->syncFromDelivery($shipment, 'delivered', $request->user());
            $this->announce($request->user(), $shipment, 'Delivered',
                $shipment->reference_no.' was delivered and received by '.$delivery->received_by.'.');
            if ($blocked) {
                // The cargo is physically delivered; the office must clear what holds the shipment stage.
                app(NotificationService::class)->forShipmentRoles($shipment, $request->user(), ['admin', 'staff'], 'delivery',
                    'Delivered, shipment stage not updated', $shipment->reference_no.': '.$blocked);
            }

            return [];
        }, 3));

        return isset($result['error'])
            ? redirect()->route('driver.show', $deliveryId)->with('error', $result['error'])
            : redirect()->route('driver.done', $deliveryId);
    }

    public function done(Request $request, int $deliveryId): View
    {
        $delivery = $this->ownDelivery($request, $deliveryId);
        $next = Delivery::query()->with('shipment.client')
            ->where('driver_user_id', $request->user()->user_id)->where('delivery_id', '<>', $deliveryId)
            ->whereIn('status', ['scheduled', 'in_transit'])
            ->whereHas('shipment', fn ($query) => $query->whereNull('archived_at'))
            ->orderByRaw("CASE WHEN status = 'in_transit' THEN 0 ELSE 1 END")->orderBy('scheduled_date')->orderBy('scheduled_time')->first();
        $todayDone = Delivery::query()->with('shipment.client')
            ->where('driver_user_id', $request->user()->user_id)->where('status', 'delivered')
            ->where('delivered_date', now()->toDateString())->orderByDesc('delivered_at')->get();

        return view('driver.done', ['delivery' => $delivery, 'shipment' => $delivery->shipment->load('client'), 'next' => $next, 'todayDone' => $todayDone]);
    }

    /** Failed attempt: reason, photo, note. The delivery goes back to Scheduled for the office to plan again. */
    public function fail(Request $request, int $deliveryId): RedirectResponse
    {
        $this->ownDelivery($request, $deliveryId);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(DeliveryEvent::FAIL_REASONS))],
            'note' => [Rule::requiredIf($request->input('reason') === 'other'), 'nullable', 'string', 'max:500'],
            'photos' => ['required', 'array', 'min:1', 'max:4'],
            'photos.*' => self::PHOTO_RULES,
        ], [
            'reason.required' => __('Choose what happened.'),
            'note.required' => __('Describe what happened.'),
            'photos.required' => __('Add a photo of the situation.'),
        ]);
        $gps = $this->gps($request);
        $photos = $this->storePhotos($request->file('photos', []), $this->proofFolder($request, $deliveryId), 'failed');
        $result = $this->withFiles($photos, fn (): array => DB::transaction(function () use ($request, $deliveryId, $data, $gps, $photos): array {
            [$delivery, $shipment] = $this->lockDelivery($request, $deliveryId);
            if (! in_array($delivery->status, ['scheduled', 'in_transit'], true)) {
                return ['error' => __('This delivery is already closed.')];
            }
            $delivery->forceFill(['status' => 'scheduled', 'started_at' => null, 'arrived_at' => null, 'eta_at' => null])->save();
            $this->event($delivery, $request->user(), 'failed', $gps, $data['reason'], $data['note'] ?? null, $photos);
            $reason = DeliveryEvent::FAIL_REASONS[$data['reason']];
            $this->announce($request->user(), $shipment, 'Delivery attempt failed',
                $shipment->reference_no.': '.$reason.'.'.(! empty($data['note']) ? ' '.$data['note'] : '').' '.'Our team will arrange another attempt.');

            return [];
        }, 3));

        return isset($result['error'])
            ? redirect()->route('driver.show', $deliveryId)->with('error', $result['error'])
            : redirect()->route('driver.index')->with('success', __('Failed attempt reported. The office will arrange another attempt.'));
    }

    /** A delivery assigned to this driver, on a shipment that is not archived; anything else is 404. */
    private function ownDelivery(Request $request, int $deliveryId): Delivery
    {
        $delivery = Delivery::query()->with('shipment')->where('driver_user_id', $request->user()->user_id)->findOrFail($deliveryId);
        abort_if(! $delivery->shipment || $delivery->shipment->archived_at !== null, 404);

        return $delivery;
    }

    /**
     * Locks the delivery and its shipment, and checks again that it is still this driver's: the
     * office may have reassigned it between the first check and the lock.
     *
     * @return array{0: Delivery, 1: Shipment}
     */
    private function lockDelivery(Request $request, int $deliveryId): array
    {
        $delivery = Delivery::query()->lockForUpdate()->findOrFail($deliveryId);
        abort_if((int) $delivery->driver_user_id !== (int) $request->user()->user_id, 404);
        $shipment = Shipment::query()->lockForUpdate()->findOrFail($delivery->shipment_id);
        abort_if($shipment->archived_at !== null, 404);

        return [$delivery, $shipment];
    }

    /** Private folder for this shipment's proof files. */
    private function proofFolder(Request $request, int $deliveryId): string
    {
        $reference = (string) $this->ownDelivery($request, $deliveryId)->shipment->reference_no;

        return 'delivery-proof/'.preg_replace('/[^A-Za-z0-9_-]/', '_', $reference);
    }

    /**
     * Runs the step; the files saved for it are deleted again when the step is refused or fails,
     * so no file is left on disk without a delivery record pointing to it.
     *
     * @param  list<string>  $paths
     * @param  callable(): array  $step
     */
    private function withFiles(array $paths, callable $step): array
    {
        try {
            $result = $step();
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }
        if (isset($result['error'])) {
            Storage::disk('local')->delete($paths);
        }

        return $result;
    }

    /** @return array{lat: ?float, lng: ?float} GPS sent by the phone, when the driver allowed location. */
    private function gps(Request $request): array
    {
        $lat = filter_var($request->input('lat'), FILTER_VALIDATE_FLOAT);
        $lng = filter_var($request->input('lng'), FILTER_VALIDATE_FLOAT);
        $valid = $lat !== false && $lng !== false && abs($lat) <= 90 && abs($lng) <= 180;

        return ['lat' => $valid ? round($lat, 7) : null, 'lng' => $valid ? round($lng, 7) : null];
    }

    /** @param array<int, UploadedFile> $files @return list<string> */
    private function storePhotos(array $files, string $folder, string $prefix): array
    {
        $paths = [];
        foreach ($files as $i => $file) {
            $name = $prefix.'_'.now()->format('Ymd-His').'_'.$i.'_'.bin2hex(random_bytes(4)).'.'.strtolower($file->guessExtension() ?: 'jpg');
            $paths[] = $file->storeAs($folder, $name, 'local');
        }

        return $paths;
    }

    private function event(Delivery $delivery, User $user, string $type, array $gps, ?string $reason = null, ?string $note = null, array $photos = []): void
    {
        DeliveryEvent::query()->create([
            'delivery_id' => $delivery->delivery_id, 'shipment_id' => $delivery->shipment_id, 'user_id' => $user->user_id,
            'type' => $type, 'reason' => $reason, 'note' => $note !== null ? mb_substr($note, 0, 500) : null,
            'photos' => $photos ?: null, 'lat' => $gps['lat'], 'lng' => $gps['lng'], 'created_at' => now(),
        ]);
    }

    /** Activity log + notification to the admins, the assigned staff and the client's users. */
    private function announce(User $driver, Shipment $shipment, string $title, string $message): void
    {
        app(ActivityLogger::class)->record($driver, 'Shipment Update', $shipment->reference_no.' · '.$title.' (driver '.$driver->full_name.')');
        app(NotificationService::class)->forShipment($shipment, $driver, 'delivery', $title, $message);
    }

    private function truckLine(Delivery $delivery, User $driver): string
    {
        $parts = array_filter([$driver->full_name, $delivery->plate_no]);

        return $parts ? ' Driver: '.implode(' · ', $parts).'.' : '';
    }

    private function back(int $deliveryId, array $result, string $success): RedirectResponse
    {
        $redirect = redirect()->route('driver.show', $deliveryId);

        return isset($result['error']) ? $redirect->with('error', $result['error']) : $redirect->with('success', $success);
    }
}

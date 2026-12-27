<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Client/DeliveryController.php
 * Feature: Client portal - My Deliveries
 * Purpose: A Shopee-style "My Deliveries" page: six tabs (To pay, Scheduled, On the way, To confirm,
 *          Completed, Problems) with counts, each card showing one date bar. It opens on the most
 *          urgent tab that has something in it (never on an empty tab while another has items).
 *          To confirm cards carry the confirm-and-rate form right on the card; Completed cards show
 *          the stars given and the shipment's rating (average of its trips). Counts and rules come
 *          from App\Services\ClientDeliveries, shared with the sidebar badge and the dashboard.
 */

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\Delivery;
use App\Services\ClientDeliveries;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    /** Where the page opens when no tab is asked for: what needs the client first, history last. */
    private const OPEN_ORDER = ['to_confirm', 'to_pay', 'on_the_way', 'scheduled', 'problems', 'completed'];

    public function index(Request $request, ClientDeliveries $deliveries): View
    {
        $clientId = (int) ($request->user()->client_id ?? 0);
        $counts = $deliveries->counts($clientId);

        $tab = (string) $request->query('tab', '');
        if (! array_key_exists($tab, ClientDeliveries::TABS)) {
            $tab = collect(self::OPEN_ORDER)->first(fn (string $key): bool => $counts[$key] > 0) ?? 'on_the_way';
        }

        $today = Carbon::today();
        if ($tab === 'to_pay') {
            $items = $deliveries->bills($clientId)->with('shipment:shipment_id,reference_no')->orderBy('due_date')->limit(50)->get()
                ->map(fn (Billing $bill): array => [
                    'kind' => 'bill',
                    'title' => $bill->billing_no,
                    'reference' => $bill->shipment?->reference_no,
                    'shipment_id' => $bill->shipment_id,
                    'amount' => (float) $bill->total_amount,
                    'part_paid' => $bill->payment_status === 'partial',
                    'bar' => $bill->due_date === null ? __('No due date')
                        : ($bill->due_date->lt($today)
                            ? __('Overdue since :date', ['date' => $bill->due_date->format('M j')])
                            : __('Due :date', ['date' => $bill->due_date->format('M j')])),
                    'tone' => $bill->due_date !== null && $bill->due_date->lt($today) ? 'danger' : 'warning',
                ]);
        } else {
            $rows = $deliveries->deliveries($clientId, $tab)->with('shipment:shipment_id,reference_no')
                ->orderByRaw("CASE WHEN status = 'arrived' THEN 0 ELSE 1 END")
                ->orderByDesc('delivery_id')->limit(50)->get();
            $ratings = $deliveries->shipmentRatings($rows->pluck('shipment_id')->unique()->values()->all());
            $photos = $this->proofPhotos($rows->pluck('delivery_id')->all());
            $items = $rows->map(fn (Delivery $delivery): array => $this->card($delivery, $tab, $ratings[$delivery->shipment_id] ?? null)
                + ['photo' => $photos[$delivery->delivery_id] ?? null, 'pod' => $this->proof($delivery, $photos[$delivery->delivery_id] ?? null)]);
        }

        return view('client.deliveries.index', [
            'tabs' => ClientDeliveries::TABS,
            'tab' => $tab,
            'counts' => $counts,
            'items' => $items,
        ]);
    }

    /** @param array{avg: float, count: int}|null $shipmentRating */
    private function card(Delivery $delivery, string $tab, ?array $shipmentRating): array
    {
        $date = fn ($value) => $value ? Carbon::parse($value)->format('M j') : null;
        $delivered = $date($delivery->delivered_date ?? $delivery->delivered_at);

        [$bar, $tone] = match ($delivery->status) {
            'scheduled' => [$date($delivery->scheduled_date)
                ? __('Scheduled for :date', ['date' => $date($delivery->scheduled_date)]).($delivery->timeLabel() ? ' · '.$delivery->timeLabel() : '')
                : __('Delivery date to be confirmed'), 'info'],
            'in_transit' => [__('Expected delivery: :date', ['date' => $date($delivery->eta_at ?? $delivery->scheduled_date) ?? __('soon')]), 'success'],
            'arrived' => [__('The truck is at your address'), 'success'],
            'delivered' => [$delivered ? __('Delivered on :date', ['date' => $delivered]) : __('Delivered'), 'success'],
            'failed' => [__('Delivery failed: :reason', ['reason' => $this->failReason($delivery) ?? __('our team will contact you')]), 'danger'],
            default => [__('Delivery cancelled'), 'danger'],
        };

        return [
            'kind' => 'delivery',
            'delivery_id' => $delivery->delivery_id,
            'title' => $delivery->shipment?->reference_no,
            'shipment_id' => $delivery->shipment_id,
            'address' => $delivery->delivery_address,
            'status' => $delivery->status,
            'bar' => $bar,
            'tone' => $tone,
            'can_rate' => $tab === 'to_confirm',
            'rating' => $tab === 'completed' ? (int) $delivery->client_rating : null,
            'issue' => (bool) $delivery->client_has_issue,
            // the shipment's rating only adds information when it has more than this one rated trip
            'shipment_rating' => $tab === 'completed' && $shipmentRating && $shipmentRating['count'] > 1 ? $shipmentRating : null,
        ];
    }

    /**
     * The driver's proof-of-delivery photos, one query for the whole list: the newest "delivered"
     * event per delivery. Served through the protected delivery.proof.photo route (owner only).
     *
     * @param  list<int>  $deliveryIds
     * @return array<int, array{url: string, more: int}>
     */
    private function proofPhotos(array $deliveryIds): array
    {
        if ($deliveryIds === []) {
            return [];
        }
        $out = [];
        $events = DB::table('delivery_events')->whereIn('delivery_id', $deliveryIds)->where('type', 'delivered')
            ->whereNotNull('photos')->orderBy('event_id')->get(['event_id', 'delivery_id', 'photos']);
        foreach ($events as $event) {                       // later events overwrite earlier ones: newest wins
            $list = json_decode((string) $event->photos, true);
            if (is_array($list) && $list !== []) {
                $out[(int) $event->delivery_id] = [
                    'url' => route('delivery.proof.photo', [$event->event_id, 0]),
                    'more' => count($list) - 1,
                    'all' => array_map(fn (int $i): string => route('delivery.proof.photo', [$event->event_id, $i]), array_keys(array_values($list))),
                ];
            }
        }

        return $out;
    }

    /**
     * Proof of delivery for a delivered card: who received it, when, the driver's remarks, every photo
     * and the receiver's signature, so the client can check it before confirming. Null when there is none.
     *
     * @param  array{url: string, more: int, all: list<string>}|null  $photos
     */
    private function proof(Delivery $delivery, ?array $photos): ?array
    {
        if ($delivery->status !== 'delivered') {
            return null;
        }
        $pod = [
            'received_by' => $delivery->received_by,
            'at' => $delivery->delivered_at?->translatedFormat('M d, Y · g:i A'),
            'remarks' => $delivery->pod_remarks,
            'photos' => $photos['all'] ?? [],
            'signature' => $delivery->pod_signature_path ? route('delivery.proof.signature', $delivery->delivery_id) : null,
        ];

        return $pod['received_by'] || $pod['photos'] || $pod['signature'] ? $pod : null;
    }

    private function failReason(Delivery $delivery): ?string
    {
        $reason = DB::table('delivery_events')->where('delivery_id', $delivery->delivery_id)->where('type', 'failed')
            ->orderByDesc('event_id')->value('reason');

        return $reason ? (string) $reason : null;
    }
}

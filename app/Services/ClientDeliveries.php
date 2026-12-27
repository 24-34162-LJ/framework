<?php

/*
 * FILE PURPOSE
 * File   : app/Services/ClientDeliveries.php
 * Feature: Client portal - deliveries, bills and ratings in one place
 * Purpose: The one source for what a client is waiting on, so every screen agrees: the My Deliveries
 *          tabs and counts, the sidebar badge, the dashboard "waiting for you" strip, and the
 *          shipment rating (the average of the stars given to that shipment's delivery trips, so
 *          rating a delivery also rates its shipment).
 */

namespace App\Services;

use App\Models\Billing;
use App\Models\Delivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ClientDeliveries
{
    /** Tab key => label, in display order */
    public const TABS = [
        'to_pay' => 'To pay',
        'scheduled' => 'Scheduled',
        'on_the_way' => 'On the way',
        'to_confirm' => 'To confirm',
        'completed' => 'Completed',
        'problems' => 'Problems',
    ];

    public const UNPAID = ['unpaid', 'partial', 'overdue'];

    public function deliveries(int $clientId, string $tab): Builder
    {
        $query = Delivery::query()->whereHas('shipment', fn (Builder $q) => $q->where('client_id', $clientId)->whereNull('archived_at'));

        return match ($tab) {
            'scheduled' => $query->where('status', 'scheduled'),
            'on_the_way' => $query->whereIn('status', ['in_transit', 'arrived']),
            'to_confirm' => $query->where('status', 'delivered')->whereNull('client_confirmed_at'),
            'completed' => $query->where('status', 'delivered')->whereNotNull('client_confirmed_at'),
            'problems' => $query->whereIn('status', ['failed', 'cancelled']),
        };
    }

    public function bills(int $clientId): Builder
    {
        return Billing::query()->where('client_id', $clientId)->whereIn('payment_status', self::UNPAID);
    }

    /** @return array<string, int> tab key => count */
    public function counts(int $clientId): array
    {
        // cached on the current request: the sidebar badge and the page both ask in one request
        $key = 'client-delivery-counts.'.$clientId;
        $request = request();
        if ($request->attributes->has($key)) {
            return $request->attributes->get($key);
        }
        $counts = [];
        foreach (array_keys(self::TABS) as $key) {
            $counts[$key] = $key === 'to_pay' ? $this->bills($clientId)->count() : $this->deliveries($clientId, $key)->count();
        }

        $request->attributes->set($key, $counts);

        return $counts;
    }

    /** Things only the client can move forward: bills to pay and deliveries to confirm. */
    public function needsYou(int $clientId): int
    {
        $counts = $this->counts($clientId);

        return $counts['to_pay'] + $counts['to_confirm'];
    }

    /** For the sidebar badge: never let a count break the page around it (shows no badge instead). */
    public function badge(int $clientId): int
    {
        if ($clientId <= 0) {
            return 0;
        }
        try {
            return $this->needsYou($clientId);
        } catch (\Illuminate\Database\QueryException) {
            return 0;
        }
    }

    /**
     * Shipment rating = average of its rated delivery trips.
     *
     * @param  list<int>  $shipmentIds
     * @return array<int, array{avg: float, count: int}>
     */
    public function shipmentRatings(array $shipmentIds): array
    {
        if ($shipmentIds === []) {
            return [];
        }

        return DB::table('deliveries')->whereIn('shipment_id', $shipmentIds)->whereNotNull('client_rating')
            ->groupBy('shipment_id')->selectRaw('shipment_id, AVG(client_rating) AS avg, COUNT(*) AS n')->get()
            ->mapWithKeys(fn ($row): array => [(int) $row->shipment_id => ['avg' => round((float) $row->avg, 1), 'count' => (int) $row->n]])
            ->all();
    }

    /** Latest delivery status per shipment (for lists), e.g. "in_transit". @return array<int, string> */
    public function latestDeliveryStatus(array $shipmentIds): array
    {
        if ($shipmentIds === []) {
            return [];
        }
        $latest = DB::table('deliveries')->whereIn('shipment_id', $shipmentIds)->groupBy('shipment_id')->selectRaw('MAX(delivery_id) AS id');

        return DB::table('deliveries')->whereIn('delivery_id', $latest)->pluck('status', 'shipment_id')
            ->mapWithKeys(fn ($status, $id): array => [(int) $id => (string) $status])->all();
    }
}

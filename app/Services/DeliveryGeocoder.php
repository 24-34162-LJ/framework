<?php

/*
 * FILE PURPOSE
 * File   : app/Services/DeliveryGeocoder.php
 * Feature: Delivery map
 * Purpose: Finds where a delivery address is on the map using OpenStreetMap's free Nominatim lookup.
 *          The result is saved on the delivery, so each address is looked up only once (and again
 *          only when the address changes). A full street address that is not found is retried with
 *          the first part removed, so "88 Gov. Drive, Brgy. X, Town, Province" still lands on the town.
 */

namespace App\Services;

use App\Models\Delivery;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeliveryGeocoder
{
    /** Makes sure the delivery has map coordinates for its address when they can be found. */
    public function locate(Delivery $delivery): void
    {
        $address = trim((string) $delivery->delivery_address);
        if ($address === '') {
            return;
        }
        $sameAddress = $delivery->geocoded_address === $address;
        // Found before, or tried in the last day without luck: don't ask the free service again.
        if ($sameAddress && ($delivery->dest_lat !== null || $delivery->geocoded_at?->gt(now()->subDay()))) {
            return;
        }

        $point = $this->lookup($address);
        $delivery->forceFill([
            'dest_lat' => $point['lat'] ?? null, 'dest_lng' => $point['lng'] ?? null,
            'geocoded_address' => $address, 'geocoded_at' => now(),
        ])->saveQuietly();
    }

    /** @return array{lat: float, lng: float}|null */
    private function lookup(string $address): ?array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $address))));
        // Try the full address, then without the street part, at most three lookups.
        for ($skip = 0; $skip < min(3, count($parts)); $skip++) {
            $query = implode(', ', array_slice($parts, $skip));
            if ($query === '') {
                break;
            }
            try {
                $rows = Http::timeout(6)->withHeaders(['User-Agent' => 'AstraTrack delivery map', 'Accept-Language' => 'en'])
                    ->get('https://nominatim.openstreetmap.org/search', ['q' => $query, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'ph'])
                    ->json();
            } catch (Throwable) {
                return null;
            }
            if (is_array($rows) && isset($rows[0]['lat'], $rows[0]['lon'])) {
                return ['lat' => round((float) $rows[0]['lat'], 7), 'lng' => round((float) $rows[0]['lon'], 7)];
            }
        }

        return null;
    }
}

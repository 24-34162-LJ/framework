<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Admin/LiveVersionController.php
 * Feature: Live updates - Admin dashboard and reports
 * Purpose: A short code that changes when the data behind the admin dashboard and reports
 *          changes. Open pages poll this (live_poll.js) and only re-download the page when it
 *          differs, instead of re-rendering the whole page every 15 s. Cached for 10 s, so many
 *          open tabs cost the database one set of small queries per 10 s. Sends an ETag and
 *          answers 304 when the browser already has the current code.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\TableFingerprint as F;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class LiveVersionController extends Controller
{
    /** The current code; the dashboard and reports also print it into the page they render. */
    public static function current(): string
    {
        return Cache::remember('admin.live.version', 10, fn (): string => sha1((string) json_encode([
            F::of('shipments', 'shipment_id', ['current_status'], ['assigned_staff_id'], ['archived_at']),
            F::of('shipment_status_updates', 'update_id'),
            F::of('billings', 'billing_id', ['payment_status'], ['total_amount']),
            F::of('payments', 'payment_id', ['verification_status'], ['amount']),
            F::of('deliveries', 'delivery_id', ['status']),
            F::of('shipment_requests', 'request_id', ['status']),
            F::of('transactions', 'transaction_id', ['status']),
            F::of('users', 'user_id', ['status']),
            F::of('clients', 'client_id', ['status']),
            F::of('identity_verifications', 'verification_id', ['status']),
            F::of('activity_log', 'activity_id'),
        ])));
    }

    public function __invoke(Request $request): JsonResponse|Response
    {
        $version = self::current();
        $etag = '"'.$version.'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'no-cache, private'];

        if (\App\Support\ETag::matches($request, $version)) {
            return response('', 304, $headers);
        }

        return response()->json(['version' => $version], 200, $headers);
    }
}

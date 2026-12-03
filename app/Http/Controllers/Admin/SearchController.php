<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/Admin/SearchController.php
 * Feature: Admin - Search
 * Purpose: Global search for admins across shipments, clients and users.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $shipments = collect();
        $clients = collect();
        $users = collect();
        $totals = ['shipments' => 0, 'clients' => 0, 'users' => 0];

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $shipmentQuery = Shipment::query()
                ->with('client')
                ->whereNull('archived_at')
                ->where(function ($query) use ($like): void {
                    $query->where('reference_no', 'like', $like)
                        ->orWhere('bl_awb_no', 'like', $like)
                        ->orWhereHas('client', fn ($clientQuery) => $clientQuery->whereAny(['client_name', 'contact_person', 'email', 'phone'], 'like', $like));
                });
            $totals['shipments'] = (clone $shipmentQuery)->count();
            $shipments = $shipmentQuery->orderByDesc('shipment_id')->limit(20)->get();

            $clientQuery = Client::query()
                ->where('client_name', 'like', $like)
                ->orWhere('email', 'like', $like);
            $totals['clients'] = (clone $clientQuery)->count();
            $clients = $clientQuery->orderBy('client_name')->limit(20)->get(['client_id', 'client_name', 'email', 'status']);

            $userQuery = User::query()->whereNull('archived_at')
                ->where(fn ($query) => $query->where('full_name', 'like', $like)->orWhere('email', 'like', $like));
            $totals['users'] = (clone $userQuery)->count();
            $users = $userQuery->orderBy('full_name')->limit(20)->get(['user_id', 'full_name', 'email', 'role', 'status']);
        }

        return view('admin.search.index', compact('q', 'shipments', 'clients', 'users', 'totals'));
    }
}

<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/SearchSuggestionController.php
 * Feature: Core
 * Purpose: Suggestions shown while typing in a search bar, limited to records the user may open.
 */

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SearchSuggestionController extends Controller
{
    private const PER_KIND = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'kinds' => ['required', 'string', 'max:80'],
            'client' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $like = '%'.addcslashes(trim($data['q']), '%_\\').'%';
        $clientId = isset($data['client']) ? (int) $data['client'] : null;

        $items = collect(array_unique(explode(',', $data['kinds'])))->flatMap(fn (string $kind) => match ($kind) {
            'shipment' => $this->shipments($user, $like, $clientId),
            'archived-shipment' => $user->role === 'admin' ? $this->shipments($user, $like, null, true) : [],
            'client' => $this->clients($user, $like),
            'bill' => $this->bills($user, $like),
            'user' => $this->users($user, $like, false),
            'archived-user' => $this->users($user, $like, true),
            default => [],
        });

        return response()->json($items->unique(fn (array $item) => $item['type'].'|'.$item['value'])->take(15)->values());
    }

    private function shipments(User $user, string $like, ?int $clientId, bool $archived = false): Collection
    {
        return Shipment::query()->with('client')
            ->when($archived, fn ($q) => $q->whereNotNull('archived_at'),
                fn ($q) => $q->when($user->role !== 'client', fn ($q) => $q->whereNull('archived_at')))
            ->when($user->role === 'staff', fn ($q) => $q->where('assigned_staff_id', $user->user_id))
            ->when($user->role === 'client', fn ($q) => $q->where('client_id', (int) $user->client_id))
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->whereAny(['reference_no', 'bl_awb_no'], 'like', $like)
            ->orderByDesc('shipment_id')->limit(self::PER_KIND)->get()
            ->map(fn (Shipment $s) => ['type' => 'Shipment', 'value' => $s->reference_no,
                'hint' => ($user->role === 'client' ? $s->bl_awb_no : $s->client?->client_name) ?? ''])->toBase();
    }

    private function clients(User $user, string $like): Collection
    {
        if ($user->role === 'client') {
            return collect();
        }

        return Client::query()->visibleTo($user)
            ->whereAny(['client_name', 'contact_person', 'email', 'phone'], 'like', $like)
            ->orderBy('client_name')->limit(self::PER_KIND)->get()
            ->map(fn (Client $c) => ['type' => 'Client', 'value' => $c->client_name, 'hint' => $c->contact_person ?? ''])->toBase();
    }

    private function bills(User $user, string $like): Collection
    {
        return DB::table('billings as b')->join('shipments as s', 's.shipment_id', '=', 'b.shipment_id')
            ->when($user->role === 'staff', fn ($q) => $q->where('s.assigned_staff_id', $user->user_id))
            ->when($user->role === 'client', fn ($q) => $q->where('b.client_id', (int) $user->client_id))
            ->where('b.billing_no', 'like', $like)
            ->orderByDesc('b.billing_id')->limit(self::PER_KIND)->get(['b.billing_no', 's.reference_no'])
            ->map(fn ($b) => ['type' => 'Bill', 'value' => $b->billing_no, 'hint' => $b->reference_no]);
    }

    private function users(User $user, string $like, bool $archived): Collection
    {
        if ($user->role !== 'admin') {
            return collect();
        }

        return User::query()->when($archived, fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->whereNull('archived_at'))
            ->whereAny(['full_name', 'email'], 'like', $like)
            ->orderBy('full_name')->limit(self::PER_KIND)->get()
            ->map(fn (User $u) => ['type' => 'User', 'value' => $u->full_name, 'hint' => $u->email ?? ''])->toBase();
    }
}

<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/FormSuggestionController.php
 * Feature: Core - Forms
 * Purpose: Suggestions for free-text form fields, taken from values already saved in the database
 *          (ports, shipper, consignee, trucker, driver ...). The user can pick one or type a new value.
 *          Only the fields listed in FIELDS can be asked for, only by admin and staff, at most 8 values.
 *          check(): tells whether a value that must be unique (email, TIN, company name, mobile) is already
 *          saved, without saying by whom, so the form can warn before saving. The record being edited is ignored.
 */

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FormSuggestionController extends Controller
{
    /** field name used in the form => [table, column] */
    public const FIELDS = [
        'shipper_name' => ['shipments', 'shipper_name'],
        'consignee_name' => ['shipments', 'consignee_name'],
        'port_of_loading' => ['shipments', 'port_of_loading'],
        'port_of_discharge' => ['shipments', 'port_of_discharge'],
        'hs_code' => ['shipments', 'hs_code'],
        'incoterm' => ['shipments', 'incoterm'],
        'trucker' => ['deliveries', 'trucker'],
        'driver_name' => ['deliveries', 'driver_name'],
        'plate_no' => ['deliveries', 'plate_no'],
        'charge_description' => ['billing_items', 'description'],
        'vessel_or_flight' => ['shipments', 'vessel_or_flight'],
        'user_full_name' => ['users', 'full_name'],
        'contact_person' => ['clients', 'contact_person'],
        'client_address' => ['clients', 'address'],
        'declaration_type' => ['customs_processing', 'declaration_type'],
        'container_size' => ['containers', 'size_type'],
    ];

    /** unique field => [table, column, id column, label prefix, name column] */
    public const UNIQUE = [
        'user_email' => ['users', 'email', 'user_id', 'USR', 'full_name'],
        'client_email' => ['clients', 'email', 'client_id', 'CL', 'client_name'],
        'client_tin' => ['clients', 'tin', 'client_id', 'CL', 'client_name'],
        'client_name' => ['clients', 'client_name', 'client_id', 'CL', 'client_name'],
        'user_phone' => ['users', 'phone', 'user_id', 'USR', 'full_name'],
        'client_phone' => ['clients', 'phone', 'client_id', 'CL', 'client_name'],
    ];

    public function check(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'staff'], true), 403);
        $field = (string) $request->query('field', '');
        abort_unless(isset(self::UNIQUE[$field]), 404);
        [$table, $column, $id, $prefix, $name] = self::UNIQUE[$field];
        $value = trim(mb_substr((string) $request->query('value', ''), 0, 255));
        if ($value === '') {
            return response()->json(['taken' => false]);
        }
        // Mobile numbers: same rule as on save (any typed form; a company may share with its own users)
        if (str_ends_with($field, '_phone')) {
            $ignore = $request->integer('ignore') ?: null;
            $owner = \App\Rules\UniquePhone::owner($value, $field === 'user_phone' ? $ignore : null, $field === 'client_phone' ? $ignore : null,
                $field === 'client_phone' ? $ignore : ($request->integer('company') ?: null));

            return response()->json(['taken' => (bool) $owner]);
        }
        $row = DB::table($table)->whereRaw('LOWER(TRIM('.$column.')) = ?', [mb_strtolower($value)])
            ->when($request->integer('ignore'), fn ($q, $ignore) => $q->where($id, '<>', $ignore))
            ->first([$id, $name]);

        // Only says whether the value is taken, never by whom
        return response()->json(['taken' => (bool) $row]);
    }

    public const LIMIT = 8;

    /**
     * Email field: before "@" the saved addresses that match (users and clients); after "@" the typed
     * name completed with the domains already used in the database, most used first (gmail.com ...).
     */
    private function emails(string $q): array
    {
        $saved = DB::table('users')->whereNotNull('email')->where('email', '<>', '')->select('email')
            ->unionAll(DB::table('clients')->whereNotNull('email')->where('email', '<>', '')->select('email'));
        if (! str_contains($q, '@')) {
            return DB::query()->fromSub($saved, 'e')
                ->when($q !== '', fn ($query) => $query->where('email', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->distinct()->orderBy('email')->limit(self::LIMIT)->pluck('email')->all();
        }
        [$local, $typed] = explode('@', $q, 2);
        if ($local === '') {
            return [];
        }
        $domains = DB::query()->fromSub($saved, 'e')->pluck('email')
            ->map(fn ($e) => mb_strtolower(trim((string) substr(strrchr((string) $e, '@') ?: '', 1))))
            ->filter(fn ($d) => $d !== '' && str_starts_with($d, mb_strtolower($typed)))
            ->countBy()->sortKeys()->sortDesc()->keys()
            ->take(self::LIMIT);

        return $domains->map(fn ($d) => $local.'@'.$d)->values()->all();
    }

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'staff'], true), 403);
        $field = (string) $request->query('field', '');
        if ($field === 'email') {
            return response()->json(['field' => $field, 'values' => $this->emails(trim(mb_substr((string) $request->query('q', ''), 0, 120)))]);
        }
        abort_unless(isset(self::FIELDS[$field]), 404);
        [$table, $column] = self::FIELDS[$field];
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 60));
        $like = '%'.addcslashes($q, '%_\\').'%';

        // Most used first, so the usual values come to the top
        $values = DB::table($table)
            ->whereNotNull($column)->where($column, '<>', '')
            ->when($q !== '', fn ($query) => $query->where($column, 'like', $like))
            ->groupBy($column)
            ->orderByRaw('COUNT(*) DESC')->orderBy($column)
            ->limit(self::LIMIT)
            ->pluck($column);

        return response()->json(['field' => $field, 'values' => $values->values()]);
    }
}

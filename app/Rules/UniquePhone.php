<?php

/*
 * FILE PURPOSE
 * File   : app/Rules/UniquePhone.php
 * Feature: Core - Validation
 * Purpose: A mobile number may belong to only one user account or client company. The only sharing
 *          allowed is between a client company and its own client user accounts. The number is compared
 *          however it was typed or saved (09171234567, +63 917 123 4567, 639171234567).
 *          owner() is also used by the live "Already used by ..." check in the forms.
 */

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class UniquePhone implements ValidationRule
{
    /**
     * @param  int|null  $exceptUser  user being edited
     * @param  int|null  $exceptClient  client company being edited
     * @param  int|null  $company  the client company this number may be shared with
     */
    public function __construct(private ?int $exceptUser = null, private ?int $exceptClient = null, private ?int $company = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! filled($value) || ! ($owner = self::owner((string) $value, $this->exceptUser, $this->exceptClient, $this->company))) {
            return;
        }
        // Who owns the number is not shown: it would reveal another person's or company's details
        $fail(__('This mobile number is already in use. Enter a different number.'));
    }

    /** The record that already uses this number, or null. */
    public static function owner(string $value, ?int $exceptUser = null, ?int $exceptClient = null, ?int $company = null): ?array
    {
        $number = PhoneNumber::normalizeInternational($value);
        if (! $number) {
            return null;
        }
        // Saved forms of the same number
        $forms = array_unique(array_filter([$number, '+'.$number, str_starts_with($number, '63') ? '0'.substr($number, 2) : null]));

        $user = DB::table('users')->whereIn('phone', $forms)
            ->when($exceptUser, fn ($q) => $q->where('user_id', '<>', $exceptUser))
            ->when($company, fn ($q) => $q->where(fn ($w) => $w->where('role', '<>', 'client')->orWhereNull('client_id')->orWhere('client_id', '<>', $company)))
            ->first(['user_id', 'full_name']);
        if ($user) {
            return ['record' => sprintf('USR-%04d', $user->user_id), 'name' => $user->full_name];
        }
        if (! \Illuminate\Support\Facades\Schema::hasTable('clients')) {
            return null;
        }
        $client = DB::table('clients')->whereIn('phone', $forms)
            ->when($exceptClient, fn ($q) => $q->where('client_id', '<>', $exceptClient))
            ->when($company, fn ($q) => $q->where('client_id', '<>', $company))
            ->first(['client_id', 'client_name']);

        return $client ? ['record' => sprintf('CL-%04d', $client->client_id), 'name' => $client->client_name] : null;
    }
}

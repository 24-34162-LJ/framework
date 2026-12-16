<?php

/*
 * FILE PURPOSE
 * File   : app/Models/Client.php
 * Feature: Database model
 * Purpose: Table clients: a client company, with its users, shipments, bills and transactions.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $table = 'clients';

    protected $primaryKey = 'client_id';

    protected $fillable = ['client_name', 'contact_person', 'email', 'phone', 'address', 'tin', 'status', 'identity_verified_at'];

    public $timestamps = false;

    /** Staff only see clients with an unarchived shipment assigned to them; admins see every client. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->role === 'admin' ? $query : $query->whereHas('shipments', fn (Builder $shipment) => $shipment
            ->where('assigned_staff_id', $user->user_id)->whereNull('archived_at'));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'client_id', 'client_id');
    }

    /** Delivery addresses with map pins; the default first. */
    public function addresses(): HasMany
    {
        return $this->hasMany(ClientAddress::class, 'client_id', 'client_id')->orderByDesc('is_default')->orderBy('label');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'client_id', 'client_id');
    }

    public function billings(): HasMany
    {
        return $this->hasMany(Billing::class, 'client_id', 'client_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'client_id', 'client_id');
    }
}

<?php

/*
 * FILE PURPOSE
 * File   : app/Models/ClientAddress.php
 * Feature: Client delivery addresses
 * Purpose: Table client_addresses: a place where a client receives cargo, with its map pin.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientAddress extends Model
{
    protected $table = 'client_addresses';

    protected $primaryKey = 'address_id';

    protected $fillable = ['client_id', 'label', 'house_no', 'street', 'place', 'lat', 'lng', 'contact_name', 'contact_phone', 'landmark', 'is_default', 'updated_by'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'is_default' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id', 'client_id');
    }

    /** "Unit 3, Rizal Street, Brgy. Santol, Mataasnakahoy, Batangas": the form the delivery saves. */
    public function fullAddress(): string
    {
        return implode(', ', array_filter([trim((string) $this->house_no), trim((string) $this->street), trim((string) $this->place)], fn ($p) => $p !== ''));
    }

    /** What the delivery form needs to fill itself in. */
    public function toFormArray(): array
    {
        return [
            'id' => $this->address_id, 'label' => $this->label, 'house_no' => (string) $this->house_no,
            'street' => (string) $this->street, 'place' => $this->place, 'lat' => $this->lat, 'lng' => $this->lng,
            'contact_name' => (string) $this->contact_name, 'contact_phone' => (string) $this->contact_phone,
            'landmark' => (string) $this->landmark, 'is_default' => $this->is_default,
        ];
    }
}

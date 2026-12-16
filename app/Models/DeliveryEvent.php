<?php

/*
 * FILE PURPOSE
 * File   : app/Models/DeliveryEvent.php
 * Feature: Driver role
 * Purpose: Table delivery_events: each step a driver records on a delivery (started, arrived,
 *          delivered, failed attempt), with its reason, note, photos and GPS.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryEvent extends Model
{
    /** "rescheduled" is written by the office when it plans a new attempt after a failed one. */
    public const TYPES = ['started', 'arrived', 'delivered', 'failed', 'delayed', 'rescheduled'];

    /** Why a driver is running late: key => English label (translated in the views). */
    public const DELAY_REASONS = [
        'traffic' => 'Heavy traffic',
        'gate_queue' => 'Long queue at the port or gate',
        'truck_problem' => 'Truck problem',
        'weather' => 'Bad weather or flooding',
        'other' => 'Other',
    ];

    /** Failed-attempt reasons: key => English label (translated in the views). */
    public const FAIL_REASONS = [
        'receiver_unavailable' => 'Receiver not available',
        'gate_refused' => 'Warehouse closed / gate refused',
        'wrong_address' => 'Wrong or incomplete address',
        'refused_cargo' => 'Receiver refused the cargo',
        'truck_or_road' => 'Truck problem or road closed',
        'other' => 'Other',
    ];

    protected $table = 'delivery_events';

    protected $primaryKey = 'event_id';

    public $timestamps = false;

    protected $fillable = ['delivery_id', 'shipment_id', 'user_id', 'type', 'reason', 'note', 'photos', 'lat', 'lng', 'created_at'];

    protected function casts(): array
    {
        return ['photos' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function reasonLabel(): ?string
    {
        $labels = $this->type === 'delayed' ? self::DELAY_REASONS : self::FAIL_REASONS;

        return $this->reason ? ($labels[$this->reason] ?? $this->reason) : null;
    }
}

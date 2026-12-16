<?php

/*
 * FILE PURPOSE
 * File   : app/Models/Delivery.php
 * Feature: Database model
 * Purpose: Table deliveries: delivery schedule and details of a shipment.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    protected $table = 'deliveries';

    protected $primaryKey = 'delivery_id';

    protected $fillable = [
        'shipment_id', 'trucker', 'plate_no', 'driver_name', 'delivery_address',
        'receiving_contact', 'scheduled_date', 'scheduled_time', 'delivered_date', 'status',
        'driver_user_id', 'started_at', 'arrived_at', 'delivered_at', 'received_by', 'pod_signature_path',
        'pod_lat', 'pod_lng', 'pod_remarks', 'scheduled_time_end', 'driver_notes', 'container_ids', 'client_address_id',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'scheduled_time' => 'string',
            'scheduled_time_end' => 'string',
            'container_ids' => 'array',
            'delivered_date' => 'date',
            'started_at' => 'datetime',
            'arrived_at' => 'datetime',
            'delivered_at' => 'datetime',
            'geocoded_at' => 'datetime',
            'last_located_at' => 'datetime',
            'client_confirmed_at' => 'datetime',
            'client_has_issue' => 'boolean',
            'eta_at' => 'datetime',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id', 'shipment_id');
    }

    /** The driver account assigned to this delivery (role "driver"). */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id', 'user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeliveryEvent::class, 'delivery_id', 'delivery_id')->orderBy('created_at')->orderBy('event_id');
    }

    /** "8:00 AM", or "8:00 – 10:00 AM" when the office gave an arrival window. */
    public function timeLabel(): ?string
    {
        if (! $this->scheduled_time) {
            return null;
        }
        $from = \Carbon\Carbon::parse($this->scheduled_time);
        if (! $this->scheduled_time_end) {
            return $from->format('g:i A');
        }
        $to = \Carbon\Carbon::parse($this->scheduled_time_end);

        return $from->format('A') === $to->format('A')
            ? $from->format('g:i').' – '.$to->format('g:i A')
            : $from->format('g:i A').' – '.$to->format('g:i A');
    }

    /** The containers on this truck: the chosen ones, or all of the shipment's when none were chosen. */
    public function tripContainers(): \Illuminate\Support\Collection
    {
        $all = $this->shipment?->containers ?? collect();
        $ids = array_map('intval', $this->container_ids ?? []);

        return $ids === [] ? $all : $all->whereIn('container_id', $ids)->values();
    }

    /** The latest failed attempt, while the office still has to plan the next one. */
    public function pendingFailure(): ?DeliveryEvent
    {
        return $this->awaitingReplan()
            ? DeliveryEvent::query()->where('delivery_id', $this->delivery_id)->where('type', 'failed')->orderByDesc('created_at')->orderByDesc('event_id')->first()
            : null;
    }

    /**
     * True after a failed attempt until the office saves the delivery again (a "rescheduled" event).
     * Until then the driver cannot start a new trip on their own.
     */
    public function awaitingReplan(): bool
    {
        $last = DeliveryEvent::query()->where('delivery_id', $this->delivery_id)
            ->whereIn('type', ['failed', 'rescheduled', 'started', 'delivered'])
            ->orderByDesc('created_at')->orderByDesc('event_id')->value('type');

        return $last === 'failed';
    }
}

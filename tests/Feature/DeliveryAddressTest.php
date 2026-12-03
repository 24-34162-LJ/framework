<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/DeliveryAddressTest.php
 * Feature: Shipment - Delivery details
 * Purpose: House no. and street are saved in front of the delivery place.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class DeliveryAddressTest extends TestCase
{
    private User $admin;

    private int $shipmentId;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('user_id');
            $table->string('full_name');
            $table->string('email');
            $table->string('password_hash')->default('x');
            $table->string('role');
            $table->string('status');
            $table->unsignedInteger('client_id')->nullable();
            $table->string('remember_token')->nullable();
        });
        Schema::create('shipments', function (Blueprint $table): void {
            $table->increments('shipment_id');
            $table->unsignedInteger('client_id')->default(1);
            $table->unsignedInteger('assigned_staff_id')->nullable();
            $table->string('reference_no');
            $table->string('current_status');
            $table->string('mode')->default('land');
            $table->date('actual_arrival_date')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('shipment_stages', function (Blueprint $table): void {
            $table->increments('stage_id');
            $table->string('stage_name');
            $table->string('stage_group');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_closed')->default(false);
        });
        Schema::create('deliveries', function (Blueprint $table): void {
            $table->increments('delivery_id');
            $table->unsignedInteger('shipment_id');
            foreach (['trucker', 'driver_name', 'plate_no', 'delivery_address', 'receiving_contact', 'scheduled_date', 'scheduled_time', 'delivered_date', 'status'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        $this->mock(\App\Services\NotificationService::class)->shouldIgnoreMissing();
        $this->mock(\App\Services\ActivityLogger::class)->shouldIgnoreMissing();
        $this->mock(\App\Services\ShipmentStageService::class, function (Mockery\MockInterface $mock): void {
            $mock->shouldReceive('syncFromDelivery')->andReturn(null);
            $mock->shouldReceive('deliveryBlocker')->andReturn(null);
            $mock->shouldIgnoreMissing();
        });
        $this->admin = User::query()->create(['full_name' => 'Admin', 'email' => 'a@x.com', 'role' => 'admin', 'status' => 'active']);
        $this->shipmentId = DB::table('shipments')->insertGetId(['reference_no' => 'AST-1', 'current_status' => 'Documents received']);
    }

    private function saveAddress(string $house, string $street, string $place)
    {
        return $this->actingAs($this->admin)->post(route('shipments.delivery.save', $this->shipmentId), [
            'delivery_house_no' => $house, 'delivery_street' => $street, 'delivery_address' => $place,
            'trucker' => '', 'driver_name' => '', 'plate_no' => '', 'scheduled_date' => now()->addDay()->format('Y-m-d'),
            'scheduled_time' => '', 'delivered_date' => '', 'status' => 'scheduled',
        ]);
    }

    public function test_house_and_street_are_saved_before_the_place(): void
    {
        $this->saveAddress('N226', ' Rizal Street, ', 'Brgy. Hubang, Alangalang, Leyte')->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('deliveries', ['delivery_address' => 'N226, Rizal Street, Brgy. Hubang, Alangalang, Leyte']);
    }

    public function test_scheduled_becomes_in_transit_when_the_shipment_is_at_trucking(): void
    {
        DB::table('shipments')->update(['current_status' => 'Trucking']);
        $this->saveAddress('', '', 'Calamba, Laguna')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Delivery details saved. Delivery status set to In transit because the shipment is at Trucking.');
        $this->assertDatabaseHas('deliveries', ['status' => 'in_transit']);
    }

    public function test_shipment_version_changes_with_the_delivery_and_is_private(): void
    {
        foreach (['customs_processing' => 'customs_id', 'containers' => 'container_id', 'shipment_documents' => 'document_id',
            'shipment_status_updates' => 'update_id', 'billings' => 'billing_id'] as $table => $key) {
            Schema::create($table, function (Blueprint $blueprint) use ($key): void {
                $blueprint->increments($key);
                $blueprint->unsignedInteger('shipment_id');
            });
        }
        $url = '/shipments/'.$this->shipmentId.'/version';
        $this->get($url)->assertRedirect();
        $version = fn () => $this->actingAs($this->admin)->getJson($url)->assertOk()->json('version');
        $before = $version();
        $this->assertSame($before, $version());
        DB::table('deliveries')->insert(['shipment_id' => $this->shipmentId, 'status' => 'scheduled']);
        $this->assertNotSame($before, $version());

        $other = User::query()->create(['full_name' => 'C', 'email' => 'c@x.com', 'role' => 'client', 'status' => 'active', 'client_id' => 2]);
        $this->actingAs($other)->getJson($url)->assertNotFound();
        $staff = User::query()->create(['full_name' => 'S', 'email' => 's@x.com', 'role' => 'staff', 'status' => 'active']);
        $this->actingAs($staff)->getJson($url)->assertNotFound();
    }

    public function test_house_and_street_stay_optional(): void
    {
        $this->saveAddress('', '', 'Calamba, Laguna')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('deliveries', ['delivery_address' => 'Calamba, Laguna']);
        $this->saveAddress('', '', '')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('deliveries', ['delivery_address' => null]);
    }

    public function test_house_without_a_place_or_too_long_is_rejected(): void
    {
        $this->saveAddress('N226', '', '')->assertSessionHasErrors('delivery_address');
        $this->saveAddress('N226', 'Rizal', str_repeat('a', 250))->assertSessionHasErrors('delivery_address');
        $this->assertDatabaseCount('deliveries', 0);
    }
}

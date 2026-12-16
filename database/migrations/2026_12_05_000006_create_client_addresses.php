<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_05_000006_create_client_addresses.php
 * Feature: Client delivery addresses
 * Purpose: The places a client wants cargo delivered (warehouse, plant, ...), each with a map pin.
 *          One is the default. The office picks one in Schedule Delivery; its pin becomes the
 *          drop-off point the driver navigates to. deliveries.client_address_id records which one.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('client_addresses')) {
            Schema::create('client_addresses', function (Blueprint $table): void {
                $table->increments('address_id');
                $table->unsignedInteger('client_id')->index();
                $table->string('label', 60);
                $table->string('house_no', 50)->nullable();
                $table->string('street', 100)->nullable();
                $table->string('place', 255);
                $table->decimal('lat', 10, 7);
                $table->decimal('lng', 10, 7);
                $table->string('contact_name', 100)->nullable();
                $table->string('contact_phone', 30)->nullable();
                $table->string('landmark', 200)->nullable();
                $table->boolean('is_default')->default(false);
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('deliveries') && ! Schema::hasColumn('deliveries', 'client_address_id')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->unsignedInteger('client_address_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deliveries') && Schema::hasColumn('deliveries', 'client_address_id')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->dropColumn('client_address_id');
            });
        }
        Schema::dropIfExists('client_addresses');
    }
};

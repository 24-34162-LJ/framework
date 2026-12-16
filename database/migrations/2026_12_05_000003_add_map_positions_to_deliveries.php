<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_05_000003_add_map_positions_to_deliveries.php
 * Feature: Delivery map
 * Purpose: Where the drop-off is on the map (looked up once from the address) and the truck's last
 *          known position, sent by the driver's phone while the trip is on the way.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deliveries') && ! Schema::hasColumn('deliveries', 'dest_lat')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->decimal('dest_lat', 10, 7)->nullable();
                $table->decimal('dest_lng', 10, 7)->nullable();
                $table->string('geocoded_address', 255)->nullable();
                $table->timestamp('geocoded_at')->nullable();
                $table->decimal('last_lat', 10, 7)->nullable();
                $table->decimal('last_lng', 10, 7)->nullable();
                $table->timestamp('last_located_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deliveries') && Schema::hasColumn('deliveries', 'dest_lat')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->dropColumn(['dest_lat', 'dest_lng', 'geocoded_address', 'geocoded_at', 'last_lat', 'last_lng', 'last_located_at']);
            });
        }
    }
};

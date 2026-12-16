<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_05_000005_add_window_notes_containers_to_deliveries.php
 * Feature: Delivery
 * Purpose: Delivery form improvements: an arrival window ("8:00 to 10:00 AM") instead of one exact
 *          time, instructions for the driver, and which containers go on this truck (split shipments).
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deliveries') && ! Schema::hasColumn('deliveries', 'scheduled_time_end')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->time('scheduled_time_end')->nullable();
                $table->string('driver_notes', 300)->nullable();
                $table->json('container_ids')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deliveries') && Schema::hasColumn('deliveries', 'scheduled_time_end')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->dropColumn(['scheduled_time_end', 'driver_notes', 'container_ids']);
            });
        }
    }
};

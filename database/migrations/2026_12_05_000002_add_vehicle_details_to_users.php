<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_05_000002_add_vehicle_details_to_users.php
 * Feature: Driver role
 * Purpose: A driver's own trucking company and truck plate number. The office delivery form fills
 *          them in when this driver is assigned, and drivers are asked for them on first sign-in.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'trucking_company')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('trucking_company', 100)->nullable();
                $table->string('plate_no', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'trucking_company')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn(['trucking_company', 'plate_no']);
            });
        }
    }
};

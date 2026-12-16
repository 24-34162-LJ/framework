<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_05_000001_add_driver_role_and_delivery_proof.php
 * Feature: Driver role
 * Purpose: Adds the "driver" user role, links a delivery to a driver account, stores the proof of
 *          delivery (receiver, signature, GPS, remarks), and keeps a log of every driver step
 *          (started, arrived, delivered, failed attempt) with its photos.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY role ENUM('client','staff','admin','driver') NOT NULL");
        }

        // Tests that build only some tables have no deliveries table; nothing to change there.
        if (Schema::hasTable('deliveries') && ! Schema::hasColumn('deliveries', 'driver_user_id')) Schema::table('deliveries', function (Blueprint $table): void {
            {
                $table->unsignedInteger('driver_user_id')->nullable()->index();
                $table->dateTime('started_at')->nullable();
                $table->dateTime('arrived_at')->nullable();
                $table->dateTime('delivered_at')->nullable();
                $table->string('received_by', 100)->nullable();
                $table->string('pod_signature_path', 255)->nullable();
                $table->decimal('pod_lat', 10, 7)->nullable();
                $table->decimal('pod_lng', 10, 7)->nullable();
                $table->string('pod_remarks', 500)->nullable();
            }
        });

        if (! Schema::hasTable('delivery_events')) {
            Schema::create('delivery_events', function (Blueprint $table): void {
                $table->increments('event_id');
                $table->unsignedInteger('delivery_id')->index();
                $table->unsignedInteger('shipment_id')->index();
                $table->unsignedInteger('user_id')->nullable();
                $table->string('type', 20);            // started | arrived | delivered | failed
                $table->string('reason', 60)->nullable();
                $table->string('note', 500)->nullable();
                $table->text('photos')->nullable();    // JSON list of private storage paths
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->dateTime('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_events');
        if (Schema::hasTable('deliveries')) Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropColumn(['driver_user_id', 'started_at', 'arrived_at', 'delivered_at', 'received_by',
                'pod_signature_path', 'pod_lat', 'pod_lng', 'pod_remarks']);
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("UPDATE users SET role = 'staff' WHERE role = 'driver'");
            DB::statement("ALTER TABLE users MODIFY role ENUM('client','staff','admin') NOT NULL");
        }
    }
};

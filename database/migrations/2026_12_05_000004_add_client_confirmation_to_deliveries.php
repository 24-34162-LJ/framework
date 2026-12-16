<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_05_000004_add_client_confirmation_to_deliveries.php
 * Feature: Delivery confirmation
 * Purpose: After a delivery, the client confirms they received everything (or reports a problem)
 *          and rates the delivery. Also the new arrival time a driver gives when running late.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deliveries') && ! Schema::hasColumn('deliveries', 'client_confirmed_at')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->timestamp('client_confirmed_at')->nullable();
                $table->unsignedInteger('client_confirmed_by')->nullable();
                $table->boolean('client_has_issue')->default(false);
                $table->unsignedTinyInteger('client_rating')->nullable();
                $table->string('client_feedback', 500)->nullable();
                $table->timestamp('eta_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deliveries') && Schema::hasColumn('deliveries', 'client_confirmed_at')) {
            Schema::table('deliveries', function (Blueprint $table): void {
                $table->dropColumn(['client_confirmed_at', 'client_confirmed_by', 'client_has_issue', 'client_rating', 'client_feedback', 'eta_at']);
            });
        }
    }
};

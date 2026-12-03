<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_11_30_000001_add_cancelled_transaction_status.php
 * Feature: Database
 * Purpose: Lets a transaction be Cancelled, matching a cancelled shipment.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ENUM only exists on MySQL/MariaDB; other drivers store the status as plain text.
        if (! Schema::hasTable('transactions') || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        DB::statement("ALTER TABLE transactions MODIFY status ENUM('pending','ongoing','completed','cancelled') NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        if (! Schema::hasTable('transactions') || ! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        // Before this status existed, cancelled shipments kept an ongoing transaction.
        DB::table('transactions')->where('status', 'cancelled')->update(['status' => 'ongoing']);
        DB::statement("ALTER TABLE transactions MODIFY status ENUM('pending','ongoing','completed') NOT NULL DEFAULT 'pending'");
    }
};

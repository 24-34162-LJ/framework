<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_04_000001_add_display_currency_to_users.php
 * Feature: Display currency
 * Purpose: Stores each user's chosen display currency (amounts stay in PHP in the database).
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'display_currency')) {
            return;
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->string('display_currency', 3)->default('PHP');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'display_currency')) {
            return;
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('display_currency');
        });
    }
};

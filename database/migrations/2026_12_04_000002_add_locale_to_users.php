<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_12_04_000002_add_locale_to_users.php
 * Feature: Language
 * Purpose: Stores each user's chosen interface language (en, tl, ja, zh_CN, ko).
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'locale')) {
            return;
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->string('locale', 5)->default('en');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'locale')) {
            return;
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};

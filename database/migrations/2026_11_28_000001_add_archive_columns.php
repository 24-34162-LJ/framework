<?php

/*
 * FILE PURPOSE
 * File   : database/migrations/2026_11_28_000001_add_archive_columns.php
 * Feature: Archive (no permanent deletes)
 * Purpose: Records are never deleted; "removing" one sets archived_at/archived_by so it can be
 *          restored from Admin > Archive. Adds those columns to users and shipment_documents
 *          (shipments already have them).
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'shipment_documents'] as $name) {
            if (! Schema::hasTable($name) || Schema::hasColumn($name, 'archived_at')) {
                continue;
            }
            Schema::table($name, function (Blueprint $table): void {
                $table->dateTime('archived_at')->nullable();
                $table->unsignedInteger('archived_by')->nullable();
                $table->string('archive_reason', 255)->nullable();
                $table->index('archived_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'shipment_documents'] as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'archived_at')) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->dropIndex([ 'archived_at']);
                    $table->dropColumn(['archived_at', 'archived_by', 'archive_reason']);
                });
            }
        }
    }
};

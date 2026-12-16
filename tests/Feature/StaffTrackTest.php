<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/StaffTrackTest.php
 * Feature: Testing - Staff dashboard tracking
 * Purpose: The staff Track box asks /staff/track for JSON; a plain visit (JavaScript off, or the
 *          address opened directly) must get a page instead of raw JSON.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StaffTrackTest extends TestCase
{
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('user_id');
            $table->string('full_name', 100);
            $table->string('email', 120);
            $table->string('password_hash', 255)->default('x');
            $table->string('role', 10);
            $table->unsignedInteger('client_id')->nullable();
            $table->string('status', 10)->default('active');
            $table->string('remember_token', 100)->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->increments('client_id');
            $table->string('client_name', 120);
        });
        Schema::create('shipment_stages', function (Blueprint $table): void {
            $table->string('stage_code', 40)->primary();
            $table->string('stage_group', 40)->nullable();
            $table->unsignedInteger('stage_order')->default(0);
        });
        Schema::create('shipments', function (Blueprint $table): void {
            $table->increments('shipment_id');
            $table->string('reference_no', 30);
            $table->string('bl_awb_no', 40)->nullable();
            $table->unsignedInteger('client_id')->nullable();
            $table->unsignedInteger('assigned_staff_id')->nullable();
            $table->string('current_status', 40)->default('Pending');
            $table->dateTime('archived_at')->nullable();
        });
        Schema::create('shipment_status_updates', function (Blueprint $table): void {
            $table->increments('update_id');
            $table->unsignedInteger('shipment_id');
            $table->string('stage', 40)->nullable();
            $table->string('remarks', 255)->nullable();
            $table->dateTime('updated_at')->nullable();
        });

        $id = DB::table('users')->insertGetId(['full_name' => 'Staff One', 'email' => 's@example.test', 'role' => 'staff']);
        $this->staff = User::query()->findOrFail($id);
        DB::table('shipments')->insert(['reference_no' => 'AST-2026-0001', 'assigned_staff_id' => $id]);
        DB::table('shipments')->insert(['reference_no' => 'AST-2026-0002', 'assigned_staff_id' => $id + 99]);
    }

    public function test_a_plain_visit_with_a_match_opens_the_shipment_page(): void
    {
        $this->actingAs($this->staff)->get('/staff/track?ref=AST-2026-0001')
            ->assertRedirect(route('shipments.show', 1));
    }

    public function test_a_plain_visit_without_a_match_returns_to_the_dashboard_with_the_message(): void
    {
        $this->actingAs($this->staff)->get('/staff/track?ref=AST-2026-0002')   // someone else's shipment
            ->assertRedirect(route('staff.dashboard'))
            ->assertSessionHas('track_error', 'No shipment matches "AST-2026-0002". Check the number and try again.');
        $this->actingAs($this->staff)->get('/staff/track?ref=')
            ->assertRedirect(route('staff.dashboard'))
            ->assertSessionHas('track_error', 'Enter a shipment reference number.');
    }

    public function test_the_dashboard_script_still_gets_json(): void
    {
        $this->actingAs($this->staff)->getJson('/staff/track?ref=AST-2026-0002')->assertNotFound()->assertJsonStructure(['error']);
        $this->actingAs($this->staff)->getJson('/staff/track?ref=')->assertStatus(400);
    }
}

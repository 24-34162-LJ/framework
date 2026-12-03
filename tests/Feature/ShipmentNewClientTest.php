<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ShipmentNewClientTest.php
 * Feature: Testing - Shipments
 * Purpose: Tests that saving a shipment with client "new" adds the company to Client Management,
 *          without duplicates, for admins only.
 */

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShipmentNewClientTest extends TestCase
{
    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $tables = [
            'users' => ['user_id', ['full_name', 'email', 'password_hash', 'role', 'client_id', 'status', 'remember_token']],
            'clients' => ['client_id', ['client_name', 'contact_person', 'email', 'phone', 'address', 'tin', 'status']],
            'shipments' => ['shipment_id', ['reference_no', 'client_id', 'assigned_staff_id', 'transaction_type', 'mode', 'bl_awb_no', 'shipper_name', 'consignee_name', 'vessel_or_flight', 'port_of_loading', 'port_of_discharge', 'hs_code', 'incoterm', 'invoice_no', 'remarks', 'currency', 'current_status', 'created_at', 'updated_at']],
            'shipment_status_updates' => ['update_id', ['shipment_id', 'stage', 'status', 'remarks', 'updated_by', 'created_at', 'updated_at']],
            'transactions' => ['transaction_id', ['client_id', 'shipment_id', 'status', 'created_at', 'updated_at']],
            'transaction_history' => ['history_id', ['transaction_id', 'event_type', 'description', 'performed_by', 'created_at']],
            'activity_log' => ['activity_id', ['activity_type', 'description', 'performed_by', 'performed_by_name', 'performed_by_role', 'details_json', 'created_at']],
        ];
        foreach ($tables as $name => [$key, $columns]) {
            Schema::create($name, function (Blueprint $table) use ($key, $columns): void {
                $table->increments($key);
                foreach ($columns as $column) {
                    $table->string($column)->nullable();
                }
            });
        }
        foreach (['admin', 'staff'] as $role) {
            DB::table('users')->insert(['full_name' => $role, 'email' => $role.'@example.com', 'role' => $role, 'status' => 'active', 'password_hash' => 'x']);
        }
        $this->admin = User::query()->where('role', 'admin')->firstOrFail();
        $this->staff = User::query()->where('role', 'staff')->firstOrFail();
        $this->mock(NotificationService::class)->shouldIgnoreMissing();
    }

    private function saveShipment(User $user, array $data = [], ?int $staffId = null): TestResponse
    {
        return $this->actingAs($user)->post(route('shipments.add.store'), [
            'data' => json_encode($data + ['client_id' => 'new', 'transaction_type' => 'import', 'mode' => 'sea', 'bl_awb_no' => 'BL1',
                'shipper_name' => 'Shipper Ltd', 'consignee_name' => 'BGS Testing Co.']),
            'assigned_staff_id' => $staffId ?? $this->staff->user_id,
        ]);
    }

    public function test_import_adds_the_consignee_and_links_the_shipment(): void
    {
        $this->saveShipment($this->admin)->assertOk();
        $client = DB::table('clients')->sole();
        $this->assertSame('BGS Testing Co.', $client->client_name);
        $this->assertSame('active', $client->status);
        $this->assertEquals($client->client_id, DB::table('shipments')->sole()->client_id);
        $this->assertEquals($client->client_id, DB::table('transactions')->sole()->client_id);
        $this->assertSame(1, DB::table('activity_log')->where('activity_type', 'Client Management')->count());
    }

    public function test_export_adds_the_shipper(): void
    {
        $this->saveShipment($this->admin, ['transaction_type' => 'export'])->assertOk();
        $this->assertSame('Shipper Ltd', DB::table('clients')->sole()->client_name);
    }

    public function test_typed_client_name_is_used_over_the_consignee(): void
    {
        $this->saveShipment($this->admin, ['client_name' => ' Typed Co '])->assertOk();
        $this->assertSame('Typed Co', DB::table('clients')->sole()->client_name);
        $this->assertSame('BGS Testing Co.', DB::table('shipments')->sole()->consignee_name);
    }

    public function test_same_company_is_reused(): void
    {
        $this->saveShipment($this->admin)->assertOk();
        $this->saveShipment($this->admin, ['bl_awb_no' => 'BL2', 'consignee_name' => 'bgs testing co.'])->assertOk();
        $this->assertSame(1, DB::table('clients')->count());
        $this->assertSame(2, DB::table('shipments')->count());
    }

    public function test_inactive_company_and_blank_name_are_refused(): void
    {
        $this->saveShipment($this->admin, ['consignee_name' => ' '])->assertStatus(422);
        DB::table('clients')->insert(['client_name' => 'BGS Testing Co.', 'status' => 'inactive']);
        $this->saveShipment($this->admin)->assertStatus(422);
        $this->assertSame(0, DB::table('shipments')->count());
    }

    public function test_refused_or_failed_save_leaves_no_client(): void
    {
        $this->saveShipment($this->admin, [], 999)->assertStatus(422);
        Schema::drop('transactions');
        $this->saveShipment($this->admin)->assertStatus(500);
        $this->assertSame(0, DB::table('clients')->count());
    }

    public function test_staff_cannot_add_a_client(): void
    {
        $this->saveShipment($this->staff)->assertStatus(403);
        $this->assertSame(0, DB::table('clients')->count());
    }

    public function test_an_inactive_existing_client_is_still_refused(): void
    {
        DB::table('clients')->insert(['client_name' => 'Old', 'status' => 'inactive']);
        $this->saveShipment($this->admin, ['client_id' => 1])->assertStatus(422);
    }
}

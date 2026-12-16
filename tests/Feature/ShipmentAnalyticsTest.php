<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ShipmentAnalyticsTest.php
 * Feature: Testing - Reports
 * Purpose: Tests the shipment report figures: opened/cleared/delivered vs previous period, on-time
 *          delivery, clearance time, days per stage, lanes, free-time risk, late, on hold and staff.
 */

namespace Tests\Feature;

use App\Services\ShipmentAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class ShipmentAnalyticsTest extends TestCase
{
    use CreatesNotificationTables;

    private int $staffId;

    private int $clientId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('shipments', function (Blueprint $table): void {
            foreach (['transaction_type', 'mode', 'port_of_discharge', 'current_status'] as $column) {
                $table->string($column, 60)->nullable();
            }
            $table->decimal('measurement_cbm', 10, 2)->nullable();
            $table->decimal('total_gross_weight', 12, 2)->nullable();
            $table->integer('total_packages')->nullable();
            foreach (['created_at', 'eta_date', 'actual_arrival_date', 'first_free_day', 'delivery_due_date', 'archived_at'] as $column) {
                $table->dateTime($column)->nullable();
            }
        });
        Schema::create('customs_processing', function (Blueprint $table): void {
            $table->increments('customs_id');
            $table->unsignedInteger('shipment_id');
            $table->string('examination_lane', 10)->nullable();
            $table->date('clearance_date')->nullable();
        });
        Schema::create('shipment_status_updates', function (Blueprint $table): void {
            $table->increments('update_id');
            $table->unsignedInteger('shipment_id');
            $table->string('stage', 60);
            $table->dateTime('updated_at');
        });

        $this->clientId = DB::table('clients')->insertGetId(['client_name' => 'Acme']);
        $this->staffId = DB::table('users')->insertGetId(['full_name' => 'Jose', 'email' => 'jose@example.com', 'role' => 'staff', 'status' => 'active']);

        // A: opened Nov 2, arrived Nov 5, green lane cleared Nov 7, delivered Nov 9 (due Nov 10: on time)
        $this->shipment('A', 'Delivered', ['created_at' => '2026-11-02', 'actual_arrival_date' => '2026-11-05', 'delivery_due_date' => '2026-11-10',
            'transaction_type' => 'import', 'mode' => 'sea', 'port_of_discharge' => 'Manila', 'measurement_cbm' => 10, 'total_gross_weight' => 1000, 'total_packages' => 5],
            'green', '2026-11-07', ['Documents received' => '2026-11-02 08:00', 'Declaration filed' => '2026-11-04 08:00', 'Released/cleared' => '2026-11-07 08:00', 'Delivered' => '2026-11-09 08:00']);
        // B: opened Nov 3, arrived Nov 4, red lane cleared Nov 12, delivered Nov 20 (due Nov 15: late)
        $this->shipment('B', 'Delivered', ['created_at' => '2026-11-03', 'actual_arrival_date' => '2026-11-04', 'delivery_due_date' => '2026-11-15',
            'transaction_type' => 'export', 'mode' => 'air', 'port_of_discharge' => 'Manila', 'measurement_cbm' => 2.5],
            'red', '2026-11-12', ['Documents received' => '2026-11-03 08:00', 'Declaration filed' => '2026-11-04 08:00', 'Released/cleared' => '2026-11-12 08:00', 'Delivered' => '2026-11-20 08:00']);
        // C: opened in October (previous period), delivered Oct 20
        $this->shipment('C', 'Delivered', ['created_at' => '2026-10-15', 'delivery_due_date' => '2026-10-25'], null, null, ['Delivered' => '2026-10-20 08:00']);
        // D: open in Examination, first free day Dec 1 (3 days past on Dec 4), due Nov 30 (4 days late)
        $this->shipment('D', 'Examination', ['created_at' => '2026-11-20', 'actual_arrival_date' => '2026-11-25', 'first_free_day' => '2026-12-01', 'delivery_due_date' => '2026-11-30']);
        // E: on hold since Nov 28, ETA Nov 30 with no arrival
        $this->shipment('E', 'On Hold', ['created_at' => '2026-11-21', 'eta_date' => '2026-11-30'], null, null, ['On Hold' => '2026-11-28 09:00']);
        // F: cancelled, not open work
        $this->shipment('F', 'Cancelled', ['created_at' => '2026-11-22', 'delivery_due_date' => '2026-11-23']);
    }

    private function shipment(string $ref, string $status, array $fields, ?string $lane = null, ?string $cleared = null, array $stages = []): void
    {
        $id = DB::table('shipments')->insertGetId(['client_id' => $this->clientId, 'assigned_staff_id' => $this->staffId, 'reference_no' => $ref, 'current_status' => $status] + $fields);
        if ($lane || $cleared) {
            DB::table('customs_processing')->insert(['shipment_id' => $id, 'examination_lane' => $lane, 'clearance_date' => $cleared]);
        }
        foreach ($stages as $stage => $at) {
            DB::table('shipment_status_updates')->insert(['shipment_id' => $id, 'stage' => $stage, 'updated_at' => $at]);
        }
    }

    private function november(): array
    {
        return app(ShipmentAnalytics::class)->summary('2026-11-01', '2026-11-30', 0, CarbonImmutable::parse('2026-12-04'));
    }

    public function test_throughput_on_time_and_clearance(): void
    {
        $k = $this->november()['kpis'];

        $this->assertSame(5, $k['opened']);          // A, B, D, E, F
        $this->assertSame(1, $k['opened_prev']);     // C
        $this->assertSame(2, $k['cleared']);
        $this->assertSame(2, $k['delivered']);
        $this->assertSame(1, $k['delivered_prev']);
        $this->assertSame(50.0, $k['on_time']);      // A on time, B late
        $this->assertSame(5.0, $k['clearance_days']); // A 2 days, B 8 days
    }

    public function test_risk_lists_as_of_today(): void
    {
        $a = $this->november();

        $this->assertSame(2, $a['kpis']['open']);    // D and E (F cancelled)
        $this->assertSame(1, $a['kpis']['on_hold']);
        $this->assertSame('D', $a['free_time'][0]->reference_no);
        $this->assertSame(-3, $a['free_time'][0]->free_days_left);
        $this->assertSame(1, $a['kpis']['free_time_past']);
        $this->assertSame('D', $a['late_list'][0]->reference_no);
        $this->assertSame(4, $a['late_list'][0]->days_late);
        $this->assertSame('E', $a['no_arrival'][0]->reference_no);
        $this->assertSame(6, $a['on_hold_list'][0]->hold_days);
    }

    public function test_stages_lanes_mix_and_staff(): void
    {
        $a = $this->november();

        $stages = collect($a['stages'])->keyBy('stage');
        $this->assertSame(1.5, $stages['Declaration filed']['days']);   // A 2 days, B 1 day
        $this->assertSame(5.5, $stages['Released/cleared']['days']);    // A 3, B 8
        $lanes = collect($a['lanes'])->keyBy('lane');
        $this->assertSame(50.0, $lanes['green']['share']);
        $this->assertSame(8.0, $lanes['red']['days']);
        $this->assertSame(['Not set' => 3, 'Import' => 1, 'Export' => 1], $a['mix']['type']); // largest first
        $this->assertSame(12.5, $a['volume']['cbm']);
        $this->assertSame(5, $a['volume']['packages']);
        $this->assertSame(['client' => 'Acme', 'shipments' => 5, 'cbm' => 12.5], $a['top_clients'][0]);
        $this->assertSame(['staff' => 'Jose', 'open' => 2, 'late' => 1, 'delivered' => 2, 'cycle_days' => 12.0], $a['staff'][0]);
        $this->assertSame(['opened' => 5, 'delivered' => 2], array_intersect_key(collect($a['trend'])->firstWhere('month', '2026-11'), ['opened' => 0, 'delivered' => 0]));
    }
}

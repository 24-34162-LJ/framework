<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/OverviewAnalyticsTest.php
 * Feature: Testing - Reports
 * Purpose: Tests the overview: headline figures come from the report services, attention items,
 *          pending payments, monthly service revenue (duties left out), and activity left out
 *          when one client is selected.
 */

namespace Tests\Feature;

use App\Services\ActivityAnalytics;
use App\Services\BillingAnalytics;
use App\Services\ClientAnalytics;
use App\Services\OverviewAnalytics;
use App\Services\ShipmentAnalytics;
use App\Services\TransactionAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class OverviewAnalyticsTest extends TestCase
{
    use CreatesNotificationTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('shipments', fn (Blueprint $t) => $t->dateTime('archived_at')->nullable());
        Schema::create('billings', function (Blueprint $t): void {
            $t->increments('billing_id');
            $t->unsignedInteger('client_id');
            $t->unsignedInteger('shipment_id');
            $t->date('billing_date');
        });
        Schema::create('billing_items', function (Blueprint $t): void {
            $t->increments('item_id');
            $t->unsignedInteger('billing_id');
            $t->string('charge_type', 40);
            $t->decimal('amount', 12, 2);
        });
        Schema::create('payments', function (Blueprint $t): void {
            $t->increments('payment_id');
            $t->unsignedInteger('billing_id');
            $t->decimal('amount', 12, 2);
            $t->string('verification_status', 10);
        });
        $client = DB::table('clients')->insertGetId(['client_name' => 'Acme']);
        $ship = DB::table('shipments')->insertGetId(['client_id' => $client, 'reference_no' => 'A']);
        $bill = DB::table('billings')->insertGetId(['client_id' => $client, 'shipment_id' => $ship, 'billing_date' => '2026-11-05']);
        DB::table('billing_items')->insert([['billing_id' => $bill, 'charge_type' => 'Duties and taxes', 'amount' => 4000], ['billing_id' => $bill, 'charge_type' => 'Brokerage fee', 'amount' => 6000]]);
        DB::table('payments')->insert([['billing_id' => $bill, 'amount' => 2500, 'verification_status' => 'pending'], ['billing_id' => $bill, 'amount' => 1000, 'verification_status' => 'verified']]);

        $this->mock(BillingAnalytics::class)->shouldReceive('summary')->andReturn([
            'period' => ['from' => '2026-11-01', 'to' => '2026-11-30', 'prev_from' => '2026-10-02', 'prev_to' => '2026-10-31'],
            'kpis' => ['service_revenue' => 6000.0, 'service_revenue_prev' => 3000.0, 'collected' => 1000.0, 'collected_prev' => 0.0, 'collection_rate' => 10.0,
                'outstanding' => 9000.0, 'overdue' => 500.0, 'overdue_bills' => 1, 'billed' => 10000.0, 'dso' => 30, 'overdue_share' => 5.6],
            'trend' => [['month' => '2026-10', 'billed' => 0, 'collected' => 0], ['month' => '2026-11', 'billed' => 10000, 'collected' => 1000]],
        ]);
        $this->mock(ShipmentAnalytics::class)->shouldReceive('summary')->andReturn([
            'kpis' => ['opened' => 3, 'opened_prev' => 1, 'delivered' => 2, 'delivered_prev' => 2, 'on_time' => 50.0, 'on_time_prev' => 100.0,
                'free_time_past' => 1, 'late' => 0, 'open' => 1, 'on_hold' => 0, 'clearance_days' => 2.5],
            'trend' => [['month' => '2026-10', 'opened' => 1], ['month' => '2026-11', 'opened' => 3]],
        ]);
        $this->mock(ClientAnalytics::class)->shouldReceive('summary')->andReturn(['kpis' => ['active' => 1, 'active_prev' => 1, 'quiet' => 2, 'new' => 0, 'repeat_rate' => 100.0, 'top5_share' => 100.0]]);
        $this->mock(TransactionAnalytics::class)->shouldReceive('summary')->andReturn([
            'kpis' => ['backlog' => 4, 'backlog_old' => 1, 'completed' => 2, 'turnaround' => 6.0, 'issues' => 3],
            'issues' => ['unpaid' => ['count' => 1, 'amount' => 700.0], 'not_closed' => ['count' => 2]],
        ]);
        $this->mock(ActivityAnalytics::class)->shouldReceive('summary')->andReturn(['kpis' => ['unusual' => 1, 'work' => 10, 'sensitive' => 2, 'after_hours' => 3]]);
    }

    private function run_(int $clientId = 0): array
    {
        return app(OverviewAnalytics::class)->summary('2026-11-01', '2026-11-30', $clientId, CarbonImmutable::parse('2026-12-04'));
    }

    public function test_headline_attention_and_trend(): void
    {
        $a = $this->run_();

        $this->assertSame(6000.0, $a['kpis']['revenue']);
        $this->assertSame(9000.0, $a['kpis']['outstanding']);
        $this->assertSame(4, $a['kpis']['open_jobs']);
        $attention = collect($a['attention'])->keyBy('key');
        $this->assertSame(1, $attention['verify']['count']);
        $this->assertSame(2500.0, $attention['verify']['amount']);
        $this->assertSame(2, $attention['not_closed']['count']);
        $this->assertSame(1, $attention['unusual']['count']);
        $this->assertSame(['month' => '2026-11', 'revenue' => 6000.0, 'collected' => 1000.0, 'shipments' => 3], $a['trend'][1]);
        $this->assertNotNull($a['snapshot']['activity']);
    }

    public function test_activity_left_out_for_one_client(): void
    {
        $a = $this->run_(1);

        $this->assertNull($a['snapshot']['activity']);
        $this->assertFalse(collect($a['attention'])->contains('key', 'unusual'));
    }
}

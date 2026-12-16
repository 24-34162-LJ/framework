<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/BillingAnalyticsTest.php
 * Feature: Testing - Reports
 * Purpose: Tests the billing report figures: billed vs previous period, service revenue without
 *          duties, collected, collection rate, overdue and aging, DSO, clients, methods and unbilled work.
 */

namespace Tests\Feature;

use App\Services\BillingAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class BillingAnalyticsTest extends TestCase
{
    use CreatesNotificationTables;

    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('current_status', 40)->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('billings', function (Blueprint $table): void {
            $table->increments('billing_id');
            $table->string('billing_no', 30);
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('shipment_id');
            $table->date('billing_date');
            $table->date('due_date')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->string('payment_status', 10)->default('unpaid');
        });
        Schema::create('billing_items', function (Blueprint $table): void {
            $table->increments('item_id');
            $table->unsignedInteger('billing_id');
            $table->string('charge_type', 40);
            $table->decimal('amount', 12, 2);
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->increments('payment_id');
            $table->unsignedInteger('billing_id');
            $table->decimal('amount', 12, 2);
            $table->date('payment_date');
            $table->string('payment_method', 30)->nullable();
            $table->string('verification_status', 10);
            $table->dateTime('verified_at')->nullable();
        });

        $this->today = CarbonImmutable::parse('2026-12-04');
        $acme = DB::table('clients')->insertGetId(['client_name' => 'Acme']);
        $bolt = DB::table('clients')->insertGetId(['client_name' => 'Bolt']);

        // November: two bills. Acme 10,000 (4,000 is duties), paid 6,000 by bank; Bolt 5,000, due Nov 10, unpaid (overdue 24 days)
        $this->bill($acme, 'BL-1', '2026-11-05', '2026-12-20', [['Brokerage fee', 6000], ['Duties and taxes', 4000]]);
        $this->pay(1, 6000, '2026-11-15', 'Bank transfer', 'verified', '2026-11-16 09:00:00');
        $this->bill($bolt, 'BL-2', '2026-11-01', '2026-11-10', [['Trucking', 5000]]);
        // October: one bill, 2,000, due Aug... paid in full in October; plus a pending payment that does not count
        $this->bill($acme, 'BL-3', '2026-10-10', '2026-10-20', [['Documentation', 2000]]);
        $this->pay(3, 2000, '2026-10-12', 'Cash', 'verified', '2026-10-12 10:00:00');
        $this->pay(2, 500, '2026-11-20', 'E-wallet', 'pending', null);
        // Very old open bill: 95+ days late
        $this->bill($bolt, 'BL-4', '2026-08-01', '2026-08-31', [['Handling', 1000]]);
        // Archived shipment: ignored everywhere
        $archived = DB::table('shipments')->insertGetId(['client_id' => $acme, 'reference_no' => 'AST-X', 'archived_at' => '2026-11-01 00:00:00']);
        DB::table('billings')->insert(['billing_no' => 'BL-X', 'client_id' => $acme, 'shipment_id' => $archived, 'billing_date' => '2026-11-02', 'due_date' => '2026-11-05', 'total_amount' => 99999]);
        // Released shipment with no bill: unbilled work
        DB::table('shipments')->insert(['client_id' => $acme, 'reference_no' => 'AST-OPEN', 'current_status' => 'Delivered', 'created_at' => '2026-11-03 00:00:00']);
    }

    private function bill(int $clientId, string $no, string $date, string $due, array $items): void
    {
        $shipment = DB::table('shipments')->insertGetId(['client_id' => $clientId, 'reference_no' => 'AST-'.$no, 'current_status' => 'Delivered']);
        $id = DB::table('billings')->insertGetId(['billing_no' => $no, 'client_id' => $clientId, 'shipment_id' => $shipment, 'billing_date' => $date, 'due_date' => $due,
            'total_amount' => array_sum(array_column($items, 1))]);
        foreach ($items as [$type, $amount]) {
            DB::table('billing_items')->insert(['billing_id' => $id, 'charge_type' => $type, 'amount' => $amount]);
        }
    }

    private function pay(int $billingId, float $amount, string $date, string $method, string $status, ?string $verifiedAt): void
    {
        DB::table('payments')->insert(['billing_id' => $billingId, 'amount' => $amount, 'payment_date' => $date, 'payment_method' => $method,
            'verification_status' => $status, 'verified_at' => $verifiedAt]);
    }

    private function november(): array
    {
        return app(BillingAnalytics::class)->summary('2026-11-01', '2026-11-30', 0, $this->today);
    }

    public function test_billed_revenue_and_collected_with_previous_period(): void
    {
        $k = $this->november()['kpis'];

        $this->assertSame(15000.0, $k['billed']);
        $this->assertSame(2, $k['bills']);
        $this->assertSame(2000.0, $k['billed_prev']);           // Oct 2 – Oct 31
        $this->assertSame(4000.0, $k['pass_through']);
        $this->assertSame(11000.0, $k['service_revenue']);      // duties are not revenue
        $this->assertSame(6000.0, $k['collected']);             // pending payment not counted
        $this->assertSame(2000.0, $k['collected_prev']);
        $this->assertSame(40.0, $k['collection_rate']);         // 6,000 of 15,000
    }

    public function test_outstanding_overdue_aging_and_dso_as_of_today(): void
    {
        $a = $this->november();

        $this->assertSame(10000.0, $a['kpis']['outstanding']);  // 4,000 + 5,000 + 1,000
        $this->assertSame(6000.0, $a['kpis']['overdue']);       // BL-2 and BL-4
        $this->assertSame(2, $a['kpis']['overdue_bills']);
        $this->assertSame(4000.0, $a['aging']['current']['amount']);
        $this->assertSame(5000.0, $a['aging']['d1_30']['amount']);
        $this->assertSame(1000.0, $a['aging']['d90']['amount']);
        $this->assertSame('BL-4', $a['overdue_list'][0]->billing_no); // oldest first
        // DSO: 10,000 outstanding / 17,000 billed in the last 90 days (Sep 6 – Dec 4) x 90
        $this->assertSame((int) round(10000 / 17000 * 90), $a['kpis']['dso']);
    }

    public function test_breakdowns(): void
    {
        $a = $this->november();

        $this->assertSame('Trucking', collect($a['charge_types'])->firstWhere('amount', 5000.0)['type']);
        $this->assertTrue(collect($a['charge_types'])->firstWhere('type', 'Duties and taxes')['pass_through']);
        $this->assertSame('Bolt', $a['top_overdue'][0]['client']);
        $this->assertSame(['Bank transfer'], array_column($a['methods'], 'method'));
        $this->assertSame(500.0, $a['pipeline']['pending']['amount']);
        $this->assertSame(10.0, $a['kpis']['avg_days_to_pay']);  // Nov 5 -> Nov 15
        $this->assertSame(1.0, $a['kpis']['avg_days_to_verify']);
        $this->assertSame(1, $a['unbilled']['count']);
        $this->assertSame('AST-OPEN', $a['unbilled']['list'][0]->reference_no);
        $nov = collect($a['trend'])->firstWhere('month', '2026-11');
        $this->assertSame(['billed' => 15000.0, 'collected' => 6000.0], ['billed' => $nov['billed'], 'collected' => $nov['collected']]);
        $this->assertCount(12, $a['trend']);
    }

    public function test_client_filter(): void
    {
        $a = app(BillingAnalytics::class)->summary('2026-11-01', '2026-11-30', 2, $this->today); // Bolt

        $this->assertSame(5000.0, $a['kpis']['billed']);
        $this->assertSame(6000.0, $a['kpis']['outstanding']);
        $this->assertSame(0, $a['unbilled']['count']);
    }
}

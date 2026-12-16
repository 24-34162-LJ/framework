<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ClientAnalyticsTest.php
 * Feature: Testing - Reports
 * Purpose: Tests the client report figures: active and new clients, repeat rate, revenue per client,
 *          concentration, scorecard, going quiet, overdue clients and unverified accounts.
 */

namespace Tests\Feature;

use App\Services\ClientAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class ClientAnalyticsTest extends TestCase
{
    use CreatesNotificationTables;

    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('clients', function (Blueprint $table): void {
            if (! Schema::hasColumn('clients', 'status')) {
                $table->string('status', 10)->default('active');
            }
            if (! Schema::hasColumn('clients', 'identity_verified_at')) {
                $table->dateTime('identity_verified_at')->nullable();
            }
        });
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dateTime('created_at')->nullable();
            $table->dateTime('archived_at')->nullable();
        });
        Schema::create('billings', function (Blueprint $table): void {
            $table->increments('billing_id');
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('shipment_id');
            $table->date('billing_date');
            $table->date('due_date')->nullable();
            $table->decimal('total_amount', 12, 2);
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
            $table->string('verification_status', 10);
        });

        foreach (['Acme', 'Bolt', 'Cora', 'Dune'] as $name) {
            $this->ids[$name] = DB::table('clients')->insertGetId(['client_name' => $name, 'status' => 'active']);
        }
        DB::table('clients')->where('client_id', $this->ids['Dune'])->update(['identity_verified_at' => '2026-01-01 00:00:00']);

        // Acme: long-time client, 2 shipments in November; bill 10,000 (4,000 duties), paid 10,000 after 10 days
        $this->ship('Acme', '2025-06-01');
        $s = $this->ship('Acme', '2026-11-03');
        $this->ship('Acme', '2026-11-20');
        $b = $this->bill('Acme', $s, '2026-11-05', '2026-11-20', [['Brokerage fee', 6000], ['Duties and taxes', 4000]]);
        DB::table('payments')->insert(['billing_id' => $b, 'amount' => 10000, 'payment_date' => '2026-11-15', 'verification_status' => 'verified']);
        // Bolt: new in November (first shipment ever), bill 2,000 due Nov 10, unpaid -> overdue
        $s = $this->ship('Bolt', '2026-11-04');
        $this->bill('Bolt', $s, '2026-11-04', '2026-11-10', [['Trucking', 2000]]);
        // Cora: shipped in October only (previous period); last shipment 80 days before Dec 4 -> going quiet? Oct 15 is 50 days: not quiet
        $this->ship('Cora', '2026-10-15');
        // Dune: last shipment Aug 1 -> 125 days quiet
        $this->ship('Dune', '2026-08-01');
    }

    private function ship(string $client, string $date): int
    {
        return DB::table('shipments')->insertGetId(['client_id' => $this->ids[$client], 'reference_no' => $client.$date, 'created_at' => $date.' 09:00:00']);
    }

    private function bill(string $client, int $shipment, string $date, string $due, array $items): int
    {
        $id = DB::table('billings')->insertGetId(['client_id' => $this->ids[$client], 'shipment_id' => $shipment, 'billing_date' => $date, 'due_date' => $due,
            'total_amount' => array_sum(array_column($items, 1))]);
        foreach ($items as [$type, $amount]) {
            DB::table('billing_items')->insert(['billing_id' => $id, 'charge_type' => $type, 'amount' => $amount]);
        }

        return $id;
    }

    private function november(): array
    {
        return app(ClientAnalytics::class)->summary('2026-11-01', '2026-11-30', 0, CarbonImmutable::parse('2026-12-04'));
    }

    public function test_key_figures(): void
    {
        $k = $this->november()['kpis'];

        $this->assertSame(2, $k['active']);          // Acme, Bolt
        $this->assertSame(1, $k['active_prev']);     // Cora (Oct 2 – Oct 31)
        $this->assertSame(1, $k['new']);             // Bolt
        $this->assertSame(50.0, $k['repeat_rate']);  // Acme has 2 shipments
        $this->assertSame(4000.0, $k['revenue_per_client']); // (6,000 + 2,000) / 2
        $this->assertSame(100.0, $k['top5_share']);
        $this->assertSame(1, $k['with_overdue']);    // Bolt
        $this->assertSame(1, $k['quiet']);           // Dune
        $this->assertSame(3, $k['unverified']);
    }

    public function test_scorecard_and_lists(): void
    {
        $a = $this->november();

        $acme = $a['scorecard'][0];
        $this->assertSame('Acme', $acme['client']);
        $this->assertSame(10000.0, $acme['billed']);
        $this->assertSame(6000.0, $acme['revenue']);
        $this->assertSame(10000.0, $acme['collected']);
        $this->assertSame(10.0, $acme['pay_days']);
        $this->assertSame('2026-11-20', $acme['last_shipment']);
        $this->assertSame(2000.0, $a['slow_payers'][0]['overdue']);
        $this->assertSame('Dune', $a['quiet_list'][0]['client']);
        $this->assertSame(125, $a['quiet_list'][0]['days_since']);
        $this->assertSame('Bolt', $a['new_list'][0]['client']);
        $this->assertSame(75.0, $a['concentration'][0]['share']);
        $this->assertSame(['month' => '2026-11', 'active' => 2, 'new' => 1], collect($a['trend'])->firstWhere('month', '2026-11'));
    }
}

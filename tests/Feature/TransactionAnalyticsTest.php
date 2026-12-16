<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/TransactionAnalyticsTest.php
 * Feature: Testing - Reports
 * Purpose: Tests the transaction report figures: opened/completed vs previous period, turnaround,
 *          cancellation rate, backlog by age, close-out issues, job value, staff and corrections.
 */

namespace Tests\Feature;

use App\Services\TransactionAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class TransactionAnalyticsTest extends TestCase
{
    use CreatesNotificationTables;

    private int $clientId;

    private int $staffId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('current_status', 60)->nullable();
            $table->dateTime('archived_at')->nullable();
        });
        Schema::create('transactions', function (Blueprint $table): void {
            $table->increments('transaction_id');
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('shipment_id');
            $table->unsignedInteger('billing_id')->nullable();
            $table->string('status', 12);
            $table->dateTime('created_at');
            $table->dateTime('completed_at')->nullable();
        });
        Schema::create('transaction_history', function (Blueprint $table): void {
            $table->increments('history_id');
            $table->unsignedInteger('transaction_id');
            $table->string('event_type', 40);
            $table->string('description', 255);
            $table->unsignedInteger('performed_by')->nullable();
            $table->dateTime('created_at');
        });
        Schema::create('billings', function (Blueprint $table): void {
            $table->increments('billing_id');
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('shipment_id');
            $table->decimal('total_amount', 12, 2);
        });
        Schema::create('payments', function (Blueprint $table): void {
            $table->increments('payment_id');
            $table->unsignedInteger('billing_id');
            $table->decimal('amount', 12, 2);
            $table->string('verification_status', 10);
        });

        $this->clientId = DB::table('clients')->insertGetId(['client_name' => 'Acme']);
        $this->staffId = DB::table('users')->insertGetId(['full_name' => 'Jose', 'email' => 'jose@example.com', 'role' => 'staff']);

        // A: opened Nov 2, completed Nov 6 (4 days), billed 10,000 fully paid
        $this->job('A', 'completed', '2026-11-02', '2026-11-06', 'Delivered', [10000], 10000);
        // B: opened Nov 3, completed Nov 23 (20 days), two bills 3,000 + 2,000, paid 1,000 -> balance 4,000
        $this->job('B', 'completed', '2026-11-03', '2026-11-23', 'Delivered', [3000, 2000], 1000);
        // C: opened in October (previous period), completed Oct 20 (5 days)
        $this->job('C', 'completed', '2026-10-15', '2026-10-20', 'Delivered', [500], 500);
        // D: ongoing since Oct 1 (64 days on Dec 4), delivered but not closed, billed 7,000
        $this->job('D', 'ongoing', '2026-10-01', null, 'Delivered', [7000], 0);
        // E: pending since Nov 30 (4 days), no bill
        $this->job('E', 'pending', '2026-11-30', null, 'Documents received', [], 0);
        // F: opened Nov 10, cancelled, no bill (not a close-out issue)
        $f = $this->job('F', 'cancelled', '2026-11-10', null, 'Cancelled', [], 0);
        DB::table('transaction_history')->insert(['transaction_id' => $f, 'event_type' => 'Authorized correction', 'description' => 'Correction Ongoing → Cancelled. Reason: client withdrew',
            'performed_by' => $this->staffId, 'created_at' => '2026-11-12 10:00:00']);
    }

    private function job(string $ref, string $status, string $opened, ?string $completed, string $stage, array $bills, float $paid): int
    {
        $shipment = DB::table('shipments')->insertGetId(['client_id' => $this->clientId, 'assigned_staff_id' => $this->staffId, 'reference_no' => $ref, 'current_status' => $stage]);
        foreach ($bills as $i => $amount) {
            $bill = DB::table('billings')->insertGetId(['client_id' => $this->clientId, 'shipment_id' => $shipment, 'total_amount' => $amount]);
            if ($i === 0 && $paid > 0) {
                DB::table('payments')->insert(['billing_id' => $bill, 'amount' => $paid, 'verification_status' => 'verified']);
            }
        }

        return DB::table('transactions')->insertGetId(['client_id' => $this->clientId, 'shipment_id' => $shipment, 'status' => $status,
            'created_at' => $opened.' 09:00:00', 'completed_at' => $completed ? $completed.' 17:00:00' : null]);
    }

    private function november(): array
    {
        return app(TransactionAnalytics::class)->summary('2026-11-01', '2026-11-30', 0, CarbonImmutable::parse('2026-12-04'));
    }

    public function test_key_figures(): void
    {
        $k = $this->november()['kpis'];

        $this->assertSame(4, $k['opened']);          // A, B, E, F
        $this->assertSame(1, $k['opened_prev']);     // C (Oct 2 – Oct 31; D opened Oct 1)
        $this->assertSame(2, $k['completed']);
        $this->assertSame(1, $k['completed_prev']);
        $this->assertSame(12.0, $k['turnaround']);   // (4 + 20) / 2
        $this->assertSame(5.0, $k['turnaround_prev']);
        $this->assertSame(25.0, $k['cancel_rate']);  // F of 4
        $this->assertSame(2, $k['backlog']);         // D, E
        $this->assertSame(1, $k['backlog_old']);     // D
        $this->assertSame(7000.0, $k['backlog_value']);
        $this->assertSame(7500.0, $k['avg_value']);  // (10,000 + 5,000) / 2
        $this->assertSame(3, $k['issues']);          // D not closed, B unpaid, E no bill
    }

    public function test_backlog_issues_staff_and_corrections(): void
    {
        $a = $this->november();

        $this->assertSame(['count' => 1, 'value' => 0.0], $a['backlog']['d0_7']);
        $this->assertSame(['count' => 1, 'value' => 7000.0], $a['backlog']['d30']);
        $this->assertSame(['d0_7' => 1, 'd8_14' => 0, 'd15_30' => 1, 'd30' => 0], $a['turnaround']);
        $this->assertSame('D', $a['oldest'][0]->reference_no);
        $this->assertSame(64, $a['oldest'][0]->age);
        $this->assertSame('D', $a['issues']['not_closed']['list'][0]->reference_no);
        $this->assertSame(4000.0, $a['issues']['unpaid']['amount']);
        $this->assertSame('E', $a['issues']['no_bill']['list'][0]->reference_no);
        $this->assertSame(['staff' => 'Jose', 'open' => 2, 'old' => 1, 'completed' => 2, 'turnaround' => 12.0], $a['staff'][0]);
        $this->assertCount(1, $a['corrections']);
        $this->assertSame('Jose', $a['corrections'][0]->by_name);
        $this->assertSame(['month' => '2026-11', 'opened' => 4, 'completed' => 2], collect($a['trend'])->firstWhere('month', '2026-11'));
    }
}

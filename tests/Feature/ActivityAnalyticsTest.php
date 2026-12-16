<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ActivityAnalyticsTest.php
 * Feature: Testing - Reports
 * Purpose: Tests the activity report figures: sign-ins kept apart from work, sensitive actions,
 *          after-hours work, per-user counts, unusual jumps, and per day / hour / weekday.
 */

namespace Tests\Feature;

use App\Services\ActivityAnalytics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class ActivityAnalyticsTest extends TestCase
{
    use CreatesNotificationTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('activity_id');
            $table->string('activity_type', 40);
            $table->string('description', 255);
            $table->unsignedInteger('performed_by')->nullable();
            $table->string('performed_by_name', 100)->nullable();
            $table->string('performed_by_role', 20)->nullable();
            $table->text('details_json')->nullable();
            $table->dateTime('created_at');
        });
        $ana = DB::table('users')->insertGetId(['full_name' => 'Ana', 'email' => 'ana@example.com', 'role' => 'admin']);
        $ben = DB::table('users')->insertGetId(['full_name' => 'Ben', 'email' => 'ben@example.com', 'role' => 'staff']);

        // Period Dec 1 (Tue) – Dec 4 (Fri) 2026; previous Nov 27 – Nov 30
        $this->log($ana, 'User Account', 'Ana logged in', '2026-12-01 09:00', 'login');
        $this->log($ana, 'User Account', 'Ana logged out', '2026-12-01 17:00', 'logout');
        $this->log($ben, 'User Account', 'Ben logged in', '2026-12-02 09:00', 'login');
        $this->log($ben, 'Billing Change', 'Bill BL-1 created', '2026-12-01 10:00');                 // routine
        foreach (['10:00', '11:00', '12:00', '13:00'] as $t) {
            $this->log($ana, 'Billing Change', 'Payment verified for bill BL-1', '2026-12-02 '.$t);   // sensitive
        }
        $this->log($ana, 'Transaction Change', 'Transaction TXN-1 corrected to Cancelled', '2026-12-02 21:30'); // sensitive, after hours
        $this->log($ben, 'Shipment Update', 'AST-1 is now at Delivered', '2026-12-03 07:15');       // after hours
        $this->log($ben, 'ID Verification', 'Viewed selfie #1', '2026-12-03 14:00');                 // not sensitive
        $this->log($ben, 'Shipment Update', 'AST-1 is now at Delivered', '2026-11-28 10:00');        // previous period (Sat)
        $this->log($ana, 'Billing Change', 'Payment verified for bill BL-0', '2026-11-27 10:00');     // previous sensitive
    }

    private function log(int $user, string $type, string $description, string $at, ?string $action = null): void
    {
        DB::table('activity_log')->insert(['activity_type' => $type, 'description' => $description, 'performed_by' => $user,
            'details_json' => $action ? json_encode(['action' => $action]) : null, 'created_at' => $at.':00']);
    }

    public function test_key_figures(): void
    {
        $a = app(ActivityAnalytics::class)->summary('2026-12-01', '2026-12-04');
        $k = $a['kpis'];

        $this->assertSame(11, $k['total']);
        $this->assertSame(8, $k['work']);
        $this->assertSame(2, $k['signins']);
        $this->assertSame(5, $k['sensitive']);
        $this->assertSame(2, $k['users']);
        $this->assertSame(2, $k['after_hours']);
        $this->assertSame(['total' => 2, 'work' => 2, 'sensitive' => 1, 'users' => 2, 'signins' => 0, 'after_hours' => 1], $k['prev']);
        $this->assertSame(1, $k['unusual']); // Ana: 5 sensitive vs 1
    }

    public function test_users_lists_and_timing(): void
    {
        $a = app(ActivityAnalytics::class)->summary('2026-12-01', '2026-12-04');

        $ana = collect($a['users'])->firstWhere('user', 'Ana');
        $this->assertSame(['actions' => 5, 'sensitive' => 5, 'sensitive_prev' => 1, 'after_hours' => 1, 'signins' => 1],
            array_intersect_key($ana, array_flip(['actions', 'sensitive', 'sensitive_prev', 'after_hours', 'signins'])));
        $this->assertSame('Ana', $a['unusual'][0]['user']);
        $this->assertSame('Transaction TXN-1 corrected to Cancelled', $a['sensitive_list'][0]->description);
        $this->assertSame(['day' => '2026-12-02', 'work' => 0, 'sensitive' => 5, 'signins' => 1], $a['daily'][1]);
        $this->assertSame(1, $a['hours'][21]);
        $this->assertSame(5, $a['weekdays']['Wed']);
        $this->assertTrue(ActivityAnalytics::isSensitive('Account Update', 'Account restored from archive'));
        $this->assertFalse(ActivityAnalytics::isSensitive('Billing Change', 'Bill BL-9 created'));
        $this->assertFalse(ActivityAnalytics::isSensitive('Billing Change', 'Payment evidence recorded for BL-9'));
    }
}

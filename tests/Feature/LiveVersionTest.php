<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/LiveVersionTest.php
 * Feature: Testing - Live updates
 * Purpose: Tests the small "has anything changed?" code the admin dashboard and reports poll:
 *          it has an ETag, answers 304 when nothing changed, changes when data changes
 *          (new rows and status edits in place), is cached, and is admin-only.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LiveVersionTest extends TestCase
{
    private const URL = '/admin/live/version';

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
        Schema::create('shipments', function (Blueprint $table): void {
            $table->increments('shipment_id');
            $table->string('reference_no', 30);
            $table->unsignedInteger('client_id')->nullable();
            $table->unsignedInteger('assigned_staff_id')->nullable();
            $table->string('current_status', 30)->default('Pending');
            $table->dateTime('archived_at')->nullable();
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('activity_id');
            $table->string('activity_type', 50);
        });
        // The other watched tables (billings, payments, …) are left out on purpose: a missing table is skipped.

        DB::table('shipments')->insert(['reference_no' => 'AST-1', 'current_status' => 'Pending']);
        Cache::flush();
    }

    private function user(string $role): User
    {
        $id = DB::table('users')->insertGetId([
            'full_name' => ucfirst($role), 'email' => $role.'@example.test', 'role' => $role,
            'client_id' => $role === 'client' ? 1 : null,
        ]);

        return User::query()->findOrFail($id);
    }

    public function test_admin_gets_version_and_etag(): void
    {
        $response = $this->actingAs($this->user('admin'))->get(self::URL);

        $response->assertOk()->assertJsonStructure(['version'])
            ->assertHeader('ETag', '"'.$response->json('version').'"');
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }

    public function test_same_etag_returns_304(): void
    {
        $admin = $this->user('admin');
        $version = $this->actingAs($admin)->get(self::URL)->json('version');

        $this->actingAs($admin)->get(self::URL, ['If-None-Match' => '"'.$version.'"'])->assertStatus(304);
    }

    public function test_304_survives_tags_rewritten_by_a_proxy_or_compression(): void
    {
        $admin = $this->user('admin');
        $version = $this->actingAs($admin)->get(self::URL)->json('version');

        foreach (['W/"'.$version.'"', '"'.$version.'-gzip"', 'W/"'.$version.'-br"', '"other", "'.$version.'"'] as $sent) {
            $this->actingAs($admin)->get(self::URL, ['If-None-Match' => $sent])->assertStatus(304);
        }
        $this->actingAs($admin)->get(self::URL, ['If-None-Match' => '"'.$version.'x"'])->assertOk();
    }

    public function test_version_changes_when_a_shipment_is_added(): void
    {
        $admin = $this->user('admin');
        $before = $this->actingAs($admin)->get(self::URL)->json('version');

        DB::table('shipments')->insert(['reference_no' => 'AST-2']);
        Cache::flush();

        $this->assertNotSame($before, $this->actingAs($admin)->get(self::URL)->json('version'));
    }

    public function test_version_changes_when_a_status_is_edited_in_place(): void
    {
        $admin = $this->user('admin');
        $before = $this->actingAs($admin)->get(self::URL)->json('version');

        DB::table('shipments')->where('reference_no', 'AST-1')->update(['current_status' => 'Delivered']);
        Cache::flush();

        $this->assertNotSame($before, $this->actingAs($admin)->get(self::URL)->json('version'));
    }

    public function test_version_is_cached_for_ten_seconds(): void
    {
        $admin = $this->user('admin');
        $before = $this->actingAs($admin)->get(self::URL)->json('version');

        DB::table('shipments')->insert(['reference_no' => 'AST-3']);   // no cache flush

        $this->assertSame($before, $this->actingAs($admin)->get(self::URL)->json('version'));
    }

    public function test_staff_and_client_are_forbidden(): void
    {
        $this->actingAs($this->user('staff'))->get(self::URL)->assertForbidden();
        $this->actingAs($this->user('client'))->get(self::URL)->assertForbidden();
    }
}

<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ClientDeliveriesPageTest.php
 * Feature: Testing - Client My Deliveries
 * Purpose: The Shopee-style My Deliveries page: six tabs with counts (To pay, Scheduled, On the way,
 *          To confirm, Completed, Problems), the right deliveries and bills in each, the date bar,
 *          the "Confirm & rate" link and stars, and that a client only ever sees their own.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientDeliveriesPageTest extends TestCase
{
    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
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
            $table->string('current_status', 40)->default('Pending');
            $table->dateTime('archived_at')->nullable();
        });
        Schema::create('deliveries', function (Blueprint $table): void {
            $table->increments('delivery_id');
            $table->unsignedInteger('shipment_id');
            $table->string('delivery_address')->nullable();
            $table->date('scheduled_date')->nullable();
            $table->string('scheduled_time')->nullable();
            $table->string('scheduled_time_end')->nullable();
            $table->date('delivered_date')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('eta_at')->nullable();
            $table->dateTime('client_confirmed_at')->nullable();
            $table->unsignedTinyInteger('client_rating')->nullable();
            $table->unsignedInteger('client_confirmed_by')->nullable();
            $table->string('client_feedback', 500)->nullable();
            $table->unsignedInteger('driver_user_id')->nullable();
            $table->string('received_by', 120)->nullable();
            $table->string('pod_signature_path')->nullable();
            $table->string('pod_remarks', 500)->nullable();
            $table->boolean('client_has_issue')->default(false);
            $table->string('status', 20);
        });
        Schema::create('delivery_events', function (Blueprint $table): void {
            $table->increments('event_id');
            $table->unsignedInteger('delivery_id');
            $table->unsignedInteger('shipment_id');
            $table->string('type', 20);
            $table->string('reason', 60)->nullable();
            $table->text('photos')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('activity_log', function (Blueprint $table): void {   // written when a delivery is confirmed
            $table->increments('activity_id');
            $table->string('activity_type', 50);
            $table->string('description', 255);
            $table->unsignedInteger('performed_by')->nullable();
            $table->string('performed_by_name', 100)->nullable();
            $table->string('performed_by_role', 10)->nullable();
            $table->text('details_json')->nullable();
            $table->dateTime('created_at')->useCurrent();
        });
        Schema::create('notifications', function (Blueprint $table): void {   // read by the page layout's bell
            $table->increments('notification_id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('shipment_id')->nullable();
            $table->string('title');
            $table->text('message');
            $table->dateTime('created_at')->nullable();
            $table->dateTime('read_at')->nullable();
        });
        (require database_path('migrations/2026_12_05_000006_create_client_addresses.php'))->up();   // used by the client layout
        Schema::create('billings', function (Blueprint $table): void {
            $table->increments('billing_id');
            $table->string('billing_no', 30);
            $table->unsignedInteger('client_id');
            $table->unsignedInteger('shipment_id')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('payment_status', 20)->default('unpaid');
        });

        $uid = DB::table('users')->insertGetId(['full_name' => 'Client One', 'email' => 'c@example.test', 'role' => 'client', 'client_id' => 1]);
        $this->client = User::query()->findOrFail($uid);

        $ship = fn (string $ref, int $client = 1, ?string $archived = null) => DB::table('shipments')->insertGetId(['reference_no' => $ref, 'client_id' => $client, 'archived_at' => $archived]);
        $deliver = fn (int $shipment, string $status, array $extra = []) => DB::table('deliveries')->insertGetId(['shipment_id' => $shipment, 'status' => $status, 'delivery_address' => 'Calamba, Laguna'] + $extra);

        $deliver($ship('AST-SCHED'), 'scheduled', ['scheduled_date' => '2026-12-20']);
        $deliver($ship('AST-ROAD'), 'in_transit', ['eta_at' => '2026-12-18 14:00:00']);
        $deliver($ship('AST-THERE'), 'arrived');
        $deliver($ship('AST-CONFIRM'), 'delivered', ['delivered_date' => '2026-12-16']);
        $deliver($ship('AST-DONE'), 'delivered', ['delivered_date' => '2026-12-10', 'client_confirmed_at' => '2026-12-11 09:00:00', 'client_rating' => 4]);
        $failed = $ship('AST-FAIL');
        $fid = $deliver($failed, 'failed');
        DB::table('delivery_events')->insert(['delivery_id' => $fid, 'shipment_id' => $failed, 'type' => 'failed', 'reason' => 'Receiver not available', 'created_at' => '2026-12-15 10:00:00']);
        $deliver($ship('AST-OTHER', 2), 'in_transit');                         // another client's
        $deliver($ship('AST-OLD', 1, '2026-12-01 00:00:00'), 'in_transit');   // archived

        DB::table('billings')->insert([
            ['billing_no' => 'BILL-UNPAID', 'client_id' => 1, 'shipment_id' => 1, 'due_date' => '2026-12-30', 'total_amount' => 12500, 'payment_status' => 'unpaid'],
            ['billing_no' => 'BILL-PART', 'client_id' => 1, 'shipment_id' => 2, 'due_date' => '2026-12-01', 'total_amount' => 800, 'payment_status' => 'partial'],
            ['billing_no' => 'BILL-PAID', 'client_id' => 1, 'shipment_id' => 3, 'due_date' => '2026-12-01', 'total_amount' => 99, 'payment_status' => 'paid'],
            ['billing_no' => 'BILL-OTHER', 'client_id' => 2, 'shipment_id' => 7, 'due_date' => '2026-12-01', 'total_amount' => 1, 'payment_status' => 'unpaid'],
        ]);
    }

    public function test_tab_counts(): void
    {
        $counts = $this->actingAs($this->client)->get('/client/deliveries')->assertOk()->viewData('counts');

        $this->assertSame(['to_pay' => 2, 'scheduled' => 1, 'on_the_way' => 2, 'to_confirm' => 1, 'completed' => 1, 'problems' => 1], $counts);
    }

    public function test_the_page_opens_on_the_most_urgent_tab_that_has_something(): void
    {
        // To confirm has 1 here, so it opens there instead of an empty tab
        $this->actingAs($this->client)->get('/client/deliveries')->assertOk()->assertSee('AST-CONFIRM')->assertDontSee('AST-ROAD');

        // nothing to confirm or pay: it opens on On the way
        DB::table('deliveries')->where('status', 'delivered')->update(['client_confirmed_at' => '2026-12-16 09:00:00']);
        DB::table('billings')->update(['payment_status' => 'paid']);
        $this->actingAs($this->client)->get('/client/deliveries')->assertOk()->assertSee('AST-ROAD');
    }

    public function test_on_the_way_shows_the_date_bar(): void
    {
        $this->actingAs($this->client)->get('/client/deliveries?tab=on_the_way')->assertOk()
            ->assertSee('AST-ROAD')->assertSee('AST-THERE')
            ->assertSee('Expected delivery: Dec 18')
            ->assertSee('The truck is at your address')
            ->assertDontSee('AST-SCHED')->assertDontSee('AST-OTHER')->assertDontSee('AST-OLD');
    }

    public function test_each_tab_lists_its_own_deliveries(): void
    {
        $tab = fn (string $key) => $this->actingAs($this->client)->get('/client/deliveries?tab='.$key)->assertOk();

        $tab('scheduled')->assertSee('AST-SCHED')->assertSee('Scheduled for Dec 20')->assertDontSee('AST-ROAD');
        $tab('to_confirm')->assertSee('AST-CONFIRM')->assertSee('Delivered on Dec 16')
            ->assertSee('Confirm &amp; rate', false)->assertSee('#deliveryConfirm', false)->assertDontSee('AST-DONE');
        $tab('completed')->assertSee('AST-DONE')->assertSee('4 out of 5 stars')->assertDontSee('AST-CONFIRM');
        $tab('problems')->assertSee('AST-FAIL')->assertSee('Delivery failed: Receiver not available');
    }

    public function test_to_pay_lists_unpaid_and_part_paid_bills_only(): void
    {
        $this->actingAs($this->client)->get('/client/deliveries?tab=to_pay')->assertOk()
            ->assertSee('BILL-UNPAID')->assertSee('Due Dec 30')
            ->assertSee('BILL-PART')->assertSee('Overdue since Dec 1')
            ->assertDontSee('BILL-PAID')->assertDontSee('BILL-OTHER');
    }

    public function test_an_unknown_tab_falls_back_to_the_most_urgent_tab(): void
    {
        $this->actingAs($this->client)->get('/client/deliveries?tab=nope')->assertOk()->assertSee('AST-CONFIRM');
    }

    public function test_a_shipment_with_several_rated_trips_shows_its_average_rating(): void
    {
        $done = (int) DB::table('shipments')->where('reference_no', 'AST-DONE')->value('shipment_id');
        DB::table('deliveries')->insert(['shipment_id' => $done, 'status' => 'delivered', 'delivered_date' => '2026-12-12',
            'client_confirmed_at' => '2026-12-12 09:00:00', 'client_rating' => 5]);

        $this->actingAs($this->client)->get('/client/deliveries?tab=completed')->assertOk()
            ->assertSee('Shipment rating 4.5 of 5 · 2 trips');
    }

    public function test_confirm_and_rate_right_on_the_card(): void
    {
        $id = (int) DB::table('deliveries')->where('status', 'delivered')->whereNull('client_confirmed_at')->value('delivery_id');

        $this->actingAs($this->client)->get('/client/deliveries?tab=to_confirm')->assertOk()
            ->assertSee('action="'.route('delivery.confirm', $id).'"', false)
            ->assertSee('name="return" value="deliveries"', false);

        $this->actingAs($this->client)->post(route('delivery.confirm', $id), ['outcome' => 'good', 'rating' => 3, 'return' => 'deliveries'])
            ->assertRedirect(route('client.deliveries', ['tab' => 'completed']))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('deliveries', ['delivery_id' => $id, 'client_rating' => 3]);
        $this->actingAs($this->client)->get('/client/deliveries?tab=completed')->assertOk()->assertSee('AST-CONFIRM');
    }

    public function test_the_sidebar_badge_counts_what_needs_the_client(): void
    {
        // 2 bills to pay + 1 delivery to confirm
        $this->actingAs($this->client)->get('/client/deliveries')->assertOk()
            ->assertSee('aria-label="3 waiting"', false);
    }

    public function test_cards_show_the_proof_photo_or_a_truck_tile(): void
    {
        $id = (int) DB::table('deliveries')->where('status', 'delivered')->whereNull('client_confirmed_at')->value('delivery_id');
        $ship = (int) DB::table('deliveries')->where('delivery_id', $id)->value('shipment_id');
        $event = DB::table('delivery_events')->insertGetId(['delivery_id' => $id, 'shipment_id' => $ship, 'type' => 'delivered',
            'photos' => json_encode(['pod/a.jpg', 'pod/b.jpg', 'pod/c.jpg']), 'created_at' => '2026-12-16 09:00:00']);

        $this->actingAs($this->client)->get('/client/deliveries?tab=to_confirm')->assertOk()
            ->assertSee('src="'.route('delivery.proof.photo', [$event, 0]).'"', false)
            ->assertSee('Proof of delivery photo for AST-CONFIRM')
            ->assertSee('+2');

        // on the way: no photo yet, a plain truck tile instead
        $this->actingAs($this->client)->get('/client/deliveries?tab=on_the_way')->assertOk()
            ->assertSee('dl-thumb is-empty', false)->assertDontSee('delivery-proof/photo', false);
    }

    public function test_delivered_cards_show_the_full_proof_of_delivery(): void
    {
        $id = (int) DB::table('deliveries')->where('status', 'delivered')->whereNull('client_confirmed_at')->value('delivery_id');
        $ship = (int) DB::table('deliveries')->where('delivery_id', $id)->value('shipment_id');
        DB::table('deliveries')->where('delivery_id', $id)->update([
            'received_by' => 'Maria Santos', 'delivered_at' => '2026-12-16 14:35:00',
            'pod_signature_path' => 'pod/sign.png', 'pod_remarks' => 'Left at gate 2',
        ]);
        $event = DB::table('delivery_events')->insertGetId(['delivery_id' => $id, 'shipment_id' => $ship, 'type' => 'delivered',
            'photos' => json_encode(['pod/a.jpg', 'pod/b.jpg']), 'created_at' => '2026-12-16 14:35:00']);

        $this->actingAs($this->client)->get('/client/deliveries?tab=to_confirm')->assertOk()
            ->assertSee('Proof of delivery')
            ->assertSee('Received by')->assertSee('Maria Santos')
            ->assertSee('Dec 16, 2026 · 2:35 PM')
            ->assertSee('Left at gate 2')
            ->assertSee('src="'.route('delivery.proof.photo', [$event, 0]).'"', false)
            ->assertSee('src="'.route('delivery.proof.photo', [$event, 1]).'"', false)
            ->assertSee('src="'.route('delivery.proof.signature', $id).'"', false)
            ->assertSee('Receiver signature');
    }

    public function test_only_clients_can_open_it(): void
    {
        $admin = User::query()->findOrFail(DB::table('users')->insertGetId(['full_name' => 'Admin', 'email' => 'a@example.test', 'role' => 'admin']));
        $this->actingAs($admin)->get('/client/deliveries')->assertForbidden();
        auth()->logout();
        $this->get('/client/deliveries')->assertRedirect();
    }
}

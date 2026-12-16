<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/DriverDeliveryTest.php
 * Feature: Testing - Driver role
 * Purpose: Tests the driver pages: a driver sees and acts only on deliveries assigned to them and
 *          cannot open office pages; Start trip / Delivered move the shipment through the stage
 *          service (and stop when the shipment is not cleared); proof photos and signature are saved
 *          and shown only to people who may see the shipment; a failed attempt sends the delivery
 *          back to Scheduled; every step notifies the office and the client.
 */

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NotificationService;
use App\Services\ShipmentStageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class DriverDeliveryTest extends TestCase
{
    use CreatesNotificationTables;

    /** A real 40x20 PNG, used for the photos and the signature. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAACgAAAAUCAIAAABwJOjsAAABkElEQVR4nGNgYOcTlVHWMrSwd/MNiU7KLCiva+2ZPGvhivXb9h45fenmg+fvvv5h5hKUkFfTNbF28gwIj0vNKa5q7OifNnfJ6k07Dxw/d/XO41cff/xn4xWRVtI0MLdz9QmOSszIL6tt6Z40c8HydVv3HD518cb9Z2+//GbiFBCXU9UxtnJkIEm1h39YbEp2UWVDe9/UOYtXbdyx/9jZK7cfvfzw/R8rj7CUooa+ma2Ld1BkQnpeaU1z18QZ85et3bL70MkL1+89ffP5FyMHv5isiraRpYO7HwNJqkNjkrMKK+rbeqfMXrRyw/Z9R89cvvXwxftvf1m4hSQV1PVMbZy9AiPi03JLqps6J0yft3TN5l0HT5y/dvfJ608/UcOWgSTVVIwJBmrGGykxwUDNeCMlJhioGW+kxAQDHXMQStgy0DEHoYQtAx1zEErYMtAxB6GELQMdcxBK2DLQMQehhC0DHXMQStgy0DEHoYQtAx1zEErYMtAxB6GELQMdc9Ap5LBloGMOQglbBjrmIJSwBQDj7qm9+Y2v9QAAAABJRU5ErkJggg==';

    private User $driver;

    private User $otherDriver;

    private int $deliveryId;

    private int $shipmentId;

    /** @var list<string> what the stage service was asked: "sync:in_transit", ... */
    private array $stageCalls = [];

    /** @var list<string> notification titles sent */
    private array $notified = [];

    private ?string $blocker = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 30)->nullable();
            }
            $table->string('locale', 5)->default('en');
            if (! Schema::hasColumn('users', 'sms_enabled')) {
                $table->boolean('sms_enabled')->default(false);
            }
            $table->string('trucking_company', 100)->nullable();
            $table->string('plate_no', 20)->nullable();
        });
        Schema::table('shipments', function (Blueprint $table): void {
            $table->string('current_status', 60)->default('Released/cleared');
            $table->string('mode', 10)->default('sea');
            $table->unsignedInteger('total_packages')->nullable();
            $table->date('actual_arrival_date')->nullable();
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });
        Schema::create('containers', function (Blueprint $table): void {
            $table->increments('container_id');
            $table->unsignedInteger('shipment_id');
            $table->string('container_no', 20);
            $table->string('seal_no', 30)->nullable();
            $table->string('size_type', 20)->nullable();
        });
        Schema::create('deliveries', function (Blueprint $table): void {
            $table->increments('delivery_id');
            $table->unsignedInteger('shipment_id');
            $table->string('trucker', 100)->nullable();
            $table->string('plate_no', 20)->nullable();
            $table->string('driver_name', 100)->nullable();
            $table->string('delivery_address', 255)->nullable();
            $table->string('receiving_contact', 150)->nullable();
            $table->date('scheduled_date')->nullable();
            $table->time('scheduled_time')->nullable();
            $table->date('delivered_date')->nullable();
            $table->string('status', 20)->default('scheduled');
        });
        (require database_path('migrations/2026_12_05_000001_add_driver_role_and_delivery_proof.php'))->up();
        (require database_path('migrations/2026_12_05_000003_add_map_positions_to_deliveries.php'))->up();
        (require database_path('migrations/2026_12_05_000004_add_client_confirmation_to_deliveries.php'))->up();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '14.2117', 'lon' => '121.1563']])]);

        $clientId = DB::table('clients')->insertGetId(['client_name' => 'Mabuhay Foods']);
        $otherClient = DB::table('clients')->insertGetId(['client_name' => 'Other Co']);
        $staff = DB::table('users')->insertGetId(['full_name' => 'Staff', 'email' => 's@x.test', 'role' => 'staff']);
        $this->driver = User::query()->findOrFail(DB::table('users')->insertGetId(['full_name' => 'Juan Driver', 'email' => 'd@x.test', 'role' => 'driver']));
        $this->otherDriver = User::query()->findOrFail(DB::table('users')->insertGetId(['full_name' => 'Pedro Driver', 'email' => 'p@x.test', 'role' => 'driver']));
        DB::table('users')->insert([
            ['full_name' => 'Client User', 'email' => 'c@x.test', 'role' => 'client', 'client_id' => $clientId],
            ['full_name' => 'Other Client', 'email' => 'o@x.test', 'role' => 'client', 'client_id' => $otherClient],
        ]);
        $this->shipmentId = DB::table('shipments')->insertGetId(['client_id' => $clientId, 'assigned_staff_id' => $staff, 'reference_no' => 'AST-2026-0323']);
        DB::table('containers')->insert(['shipment_id' => $this->shipmentId, 'container_no' => 'MSKU4821903', 'size_type' => "40' HC"]);
        $this->deliveryId = DB::table('deliveries')->insertGetId(['shipment_id' => $this->shipmentId, 'trucker' => 'ABC Trucking',
            'plate_no' => 'NBC 4821', 'delivery_address' => 'Lot 12 Industrial Ave, Calamba, Laguna', 'receiving_contact' => 'Rosa Santos · 09175550142',
            'scheduled_date' => now()->toDateString(), 'status' => 'scheduled', 'driver_user_id' => $this->driver->user_id]);
        $otherShipment = DB::table('shipments')->insertGetId(['client_id' => $otherClient, 'reference_no' => 'AST-2026-0999']);
        DB::table('deliveries')->insert(['shipment_id' => $otherShipment, 'delivery_address' => 'Elsewhere',
            'scheduled_date' => now()->toDateString(), 'status' => 'scheduled', 'driver_user_id' => $this->otherDriver->user_id]);

        $stages = Mockery::mock(ShipmentStageService::class);
        $stages->shouldReceive('deliveryBlocker')->andReturnUsing(fn () => $this->blocker);
        $stages->shouldReceive('syncFromDelivery')->andReturnUsing(function (Shipment $shipment, string $status): ?string {
            $this->stageCalls[] = 'sync:'.$status;

            return null;
        });
        $this->app->instance(ShipmentStageService::class, $stages);
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('forShipment', 'forShipmentRoles', 'forUsers')->andReturnUsing(function (...$args): void {
            $this->notified[] = is_string($args[3] ?? null) && ! is_array($args[2]) ? $args[3] : (string) ($args[4] ?? '');
        });
        $this->app->instance(NotificationService::class, $notifications);
        $this->app->instance(ActivityLogger::class, Mockery::mock(ActivityLogger::class)->shouldIgnoreMissing());
        Storage::fake('local');
    }

    private function photo(string $name = 'cargo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    public function test_driver_sees_only_their_own_deliveries_and_no_office_pages(): void
    {
        $this->actingAs($this->driver)->get(route('driver.index'))->assertOk()
            ->assertSeeText('AST-2026-0323')->assertSeeText('Mabuhay Foods')->assertDontSeeText('AST-2026-0999');
        $this->actingAs($this->driver)->get(route('driver.show', $this->deliveryId))->assertOk()
            ->assertSeeText('Lot 12 Industrial Ave')->assertSeeText('Start trip')->assertSee('tel:09175550142', false);

        $foreign = (int) DB::table('deliveries')->where('driver_user_id', $this->otherDriver->user_id)->value('delivery_id');
        $this->actingAs($this->driver)->get(route('driver.show', $foreign))->assertNotFound();
        $this->actingAs($this->driver)->post(route('driver.start', $foreign))->assertNotFound();

        $this->actingAs($this->driver)->get('/search-suggestions?q=AST')->assertForbidden();
        $this->actingAs($this->driver)->get(route('shipments.edit', $this->shipmentId))->assertForbidden();
        $staff = User::query()->where('role', 'staff')->firstOrFail();
        $this->actingAs($staff)->get(route('driver.index'))->assertForbidden();
    }

    public function test_start_and_arrive_move_the_delivery_and_tell_everyone(): void
    {
        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId), ['lat' => '14.2117', 'lng' => '121.1563'])
            ->assertRedirect(route('driver.show', $this->deliveryId))->assertSessionHas('success');
        $delivery = DB::table('deliveries')->where('delivery_id', $this->deliveryId)->first();
        $this->assertSame('in_transit', $delivery->status);
        $this->assertNotNull($delivery->started_at);
        $this->assertSame(['sync:in_transit'], $this->stageCalls);
        $this->assertContains('Out for delivery', $this->notified);
        $this->assertSame(14.2117, (float) DB::table('delivery_events')->where('type', 'started')->value('lat'));

        $this->actingAs($this->driver)->post(route('driver.arrive', $this->deliveryId))->assertSessionHas('success');
        $this->assertNotNull(DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('arrived_at'));
        $this->assertContains('Driver arrived', $this->notified);
        $this->actingAs($this->driver)->get(route('driver.show', $this->deliveryId))->assertSeeText('Take proof of delivery');
    }

    public function test_live_map_shares_the_truck_only_during_the_trip_and_only_with_the_right_people(): void
    {
        // Before the trip, the driver's phone may not report a position.
        $this->actingAs($this->driver)->post(route('driver.position', $this->deliveryId), ['lat' => 14.3, 'lng' => 121.0])->assertStatus(409);

        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId));
        $this->actingAs($this->driver)->post(route('driver.position', $this->deliveryId), ['lat' => 14.3712, 'lng' => 120.9405])->assertNoContent();
        $this->actingAs($this->otherDriver)->post(route('driver.position', $this->deliveryId), ['lat' => 1, 'lng' => 1])->assertNotFound();

        $this->actingAs($this->driver)->get(route('driver.show', $this->deliveryId))->assertOk()->assertSee('data-delivery-map', false);
        $client = User::query()->where('email', 'c@x.test')->firstOrFail();
        $this->actingAs($client)->getJson(route('delivery.map', $this->deliveryId))->assertOk()
            ->assertJsonPath('status', 'in_transit')->assertJsonPath('truck.lat', 14.3712)->assertJsonPath('dest.lng', 121.1563);
        $other = User::query()->where('email', 'o@x.test')->firstOrFail();
        $this->actingAs($other)->getJson(route('delivery.map', $this->deliveryId))->assertNotFound();

        // Once delivered, the truck is no longer shown.
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['status' => 'delivered']);
        $this->actingAs($client)->getJson(route('delivery.map', $this->deliveryId))->assertJsonPath('truck', null);
    }

    public function test_driver_can_send_a_new_arrival_time_while_on_the_way(): void
    {
        $this->actingAs($this->driver)->post(route('driver.delay', $this->deliveryId), ['reason' => 'traffic', 'eta' => '15:30'])
            ->assertSessionHas('error');

        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId));
        $this->actingAs($this->driver)->post(route('driver.delay', $this->deliveryId), ['reason' => 'other', 'eta' => '15:30'])
            ->assertSessionHasErrors('note');
        $this->actingAs($this->driver)->post(route('driver.delay', $this->deliveryId), ['reason' => 'traffic', 'eta' => '15:30'])
            ->assertSessionHas('success');

        $this->assertSame('15:30', Delivery::query()->findOrFail($this->deliveryId)->eta_at->format('H:i'));
        $this->assertSame('traffic', DB::table('delivery_events')->where('type', 'delayed')->value('reason'));
        $this->assertContains('Delivery running late', $this->notified);
        $this->actingAs($this->driver)->get(route('driver.show', $this->deliveryId))->assertSeeText('Heavy traffic');
    }

    public function test_client_confirms_and_rates_a_delivered_shipment_once_and_gets_a_receipt(): void
    {
        $client = User::query()->where('email', 'c@x.test')->firstOrFail();
        $otherClient = User::query()->where('email', 'o@x.test')->firstOrFail();
        $staff = User::query()->where('role', 'staff')->firstOrFail();

        // Not delivered yet: no receipt and nothing to confirm.
        $this->actingAs($client)->get(route('delivery.receipt', $this->deliveryId))->assertNotFound();
        $this->actingAs($client)->post(route('delivery.confirm', $this->deliveryId), ['outcome' => 'good', 'rating' => 5])
            ->assertSessionHas('error');

        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['status' => 'delivered', 'received_by' => 'Rosa Santos', 'delivered_at' => now()]);
        $this->actingAs($client)->get(route('delivery.receipt', $this->deliveryId))->assertOk()
            ->assertSeeText('DR-AST-2026-0323')->assertSeeText('MSKU4821903')->assertSeeText('Rosa Santos')->assertSeeText('Not confirmed by the client yet.');
        $this->actingAs($this->driver)->get(route('delivery.receipt', $this->deliveryId))->assertOk();
        $this->actingAs($otherClient)->get(route('delivery.receipt', $this->deliveryId))->assertNotFound();

        $this->actingAs($otherClient)->post(route('delivery.confirm', $this->deliveryId), ['outcome' => 'good', 'rating' => 5])->assertNotFound();
        $this->actingAs($staff)->post(route('delivery.confirm', $this->deliveryId), ['outcome' => 'good', 'rating' => 5])->assertForbidden();
        $this->actingAs($client)->post(route('delivery.confirm', $this->deliveryId), ['outcome' => 'issue', 'rating' => 2])
            ->assertSessionHasErrors('feedback');

        $this->actingAs($client)->post(route('delivery.confirm', $this->deliveryId), ['outcome' => 'issue', 'rating' => 2, 'feedback' => 'One carton wet'])
            ->assertSessionHas('success');
        $delivery = Delivery::query()->findOrFail($this->deliveryId);
        $this->assertTrue($delivery->client_has_issue);
        $this->assertSame(2, (int) $delivery->client_rating);
        $this->assertContains('Client reported a delivery problem', $this->notified);

        // Only once.
        $this->actingAs($client)->post(route('delivery.confirm', $this->deliveryId), ['outcome' => 'good', 'rating' => 5])->assertSessionHas('error');
        $this->assertSame(2, (int) Delivery::query()->findOrFail($this->deliveryId)->client_rating);
        $this->actingAs($client)->get(route('delivery.receipt', $this->deliveryId))->assertSeeText('Received with a problem reported')->assertSeeText('One carton wet');
    }

    public function test_start_waits_when_the_shipment_is_not_cleared(): void
    {
        $this->blocker = 'The shipment stays at Duties paid: Trucking needs bills paid.';
        $this->actingAs($this->driver)->get(route('driver.show', $this->deliveryId))
            ->assertSeeText('This delivery cannot start yet')->assertDontSeeText('Start trip');
        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId))->assertSessionHas('error');
        $this->assertSame('scheduled', DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('status'));
        $this->assertSame([], $this->stageCalls);
        $this->assertSame([], $this->notified);
    }

    public function test_proof_of_delivery_closes_the_delivery_and_is_shown_only_to_the_right_people(): void
    {
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['status' => 'in_transit', 'started_at' => now()]);

        $this->actingAs($this->driver)->post(route('driver.deliver', $this->deliveryId), ['received_by' => 'Rosa Santos'])
            ->assertSessionHasErrors(['photos', 'signature']);
        $this->assertSame('in_transit', DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('status'));

        $this->actingAs($this->driver)->post(route('driver.deliver', $this->deliveryId), [
            'photos' => [$this->photo(), $this->photo('seal.png')], 'received_by' => 'Rosa Santos',
            'signature' => 'data:image/png;base64,'.self::PNG, 'seals_intact' => '1', 'remarks' => '3 cartons dented', 'lat' => '14.2', 'lng' => '121.1',
        ])->assertRedirect(route('driver.done', $this->deliveryId));

        $delivery = DB::table('deliveries')->where('delivery_id', $this->deliveryId)->first();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(now()->toDateString(), substr((string) $delivery->delivered_date, 0, 10));
        $this->assertSame('Rosa Santos', $delivery->received_by);
        $this->assertSame('3 cartons dented', $delivery->pod_remarks);
        Storage::disk('local')->assertExists($delivery->pod_signature_path);
        $event = DB::table('delivery_events')->where('type', 'delivered')->first();
        $this->assertCount(2, json_decode($event->photos, true));
        $this->assertSame(['sync:delivered'], $this->stageCalls);
        $this->assertContains('Delivered', $this->notified);

        $this->actingAs($this->driver)->get(route('driver.done', $this->deliveryId))->assertSeeText('Received by Rosa Santos');
        $client = User::query()->where('email', 'c@x.test')->firstOrFail();
        $this->actingAs($client)->get(route('delivery.proof.photo', [$event->event_id, 0]))->assertOk();
        $this->actingAs($client)->get(route('delivery.proof.signature', $this->deliveryId))->assertOk();
        $stranger = User::query()->where('email', 'o@x.test')->firstOrFail();
        $this->actingAs($stranger)->get(route('delivery.proof.photo', [$event->event_id, 0]))->assertNotFound();
        $this->actingAs($this->otherDriver)->get(route('delivery.proof.signature', $this->deliveryId))->assertNotFound();

        // Closed: no more steps
        $this->actingAs($this->driver)->post(route('driver.fail', $this->deliveryId), ['reason' => 'other', 'note' => 'x', 'photos' => [$this->photo()]])
            ->assertSessionHas('error');
    }

    public function test_failed_attempt_sends_the_delivery_back_to_scheduled(): void
    {
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['status' => 'in_transit', 'started_at' => now(), 'arrived_at' => now()]);

        $this->actingAs($this->driver)->post(route('driver.fail', $this->deliveryId), ['reason' => 'other', 'photos' => [$this->photo()]])
            ->assertSessionHasErrors('note');
        $this->actingAs($this->driver)->post(route('driver.fail', $this->deliveryId), ['reason' => 'gate_refused', 'note' => 'Closed for inventory', 'photos' => [$this->photo()]])
            ->assertRedirect(route('driver.index'));

        $delivery = DB::table('deliveries')->where('delivery_id', $this->deliveryId)->first();
        $this->assertSame('scheduled', $delivery->status);
        $this->assertNull($delivery->started_at);
        $this->assertNull($delivery->arrived_at);
        $event = DB::table('delivery_events')->where('type', 'failed')->first();
        $this->assertSame('gate_refused', $event->reason);
        $this->assertSame('Closed for inventory', $event->note);
        $this->assertContains('Delivery attempt failed', $this->notified);
        $this->assertSame([], $this->stageCalls, 'a failed attempt never moves the shipment stage');
    }

    public function test_driver_cannot_start_a_delivery_scheduled_for_a_later_day(): void
    {
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['scheduled_date' => now()->addDays(2)->toDateString()]);

        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId))->assertSessionHas('error');
        $this->assertSame('scheduled', DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('status'));
    }

    public function test_refused_proof_of_delivery_leaves_no_files_behind(): void
    {
        // Still scheduled, so "Delivered" is refused: the uploaded photo and signature must not stay on disk.
        $this->actingAs($this->driver)->post(route('driver.deliver', $this->deliveryId), [
            'photos' => [$this->photo()], 'received_by' => 'Rosa Santos', 'signature' => 'data:image/png;base64,'.self::PNG,
        ])->assertSessionHas('error');

        $this->assertSame([], Storage::disk('local')->allFiles('delivery-proof'));
    }

    public function test_previous_driver_cannot_act_on_a_reassigned_delivery(): void
    {
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['driver_user_id' => $this->otherDriver->user_id]);

        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId))->assertNotFound();
        $this->actingAs($this->driver)->post(route('driver.position', $this->deliveryId), ['lat' => 14.2, 'lng' => 121.1])->assertNotFound();
    }

    public function test_driver_with_open_deliveries_cannot_be_deactivated_archived_or_moved_to_another_role(): void
    {
        $admin = User::query()->findOrFail(DB::table('users')->insertGetId(['full_name' => 'Admin', 'email' => 'a@x.test', 'role' => 'admin', 'status' => 'active']));
        DB::table('users')->where('user_id', $this->driver->user_id)->update(['status' => 'active']);

        foreach ([['action' => 'toggle'], ['action' => 'delete', 'confirm_text' => 'ARCHIVE'],
            ['action' => 'edit', 'full_name' => 'Juan Driver', 'email' => 'd@x.test', 'role' => 'staff', 'status' => 'active']] as $form) {
            $this->actingAs($admin)->post(route('admin.users.save'), $form + ['user_id' => $this->driver->user_id])
                ->assertSessionHasErrors('role');
        }
        $this->assertSame('active', DB::table('users')->where('user_id', $this->driver->user_id)->value('status'));
        $this->assertSame('driver', DB::table('users')->where('user_id', $this->driver->user_id)->value('role'));

        // Once the delivery is done, the account can be deactivated.
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['status' => 'delivered']);
        $this->actingAs($admin)->post(route('admin.users.save'), ['action' => 'toggle', 'user_id' => $this->driver->user_id])
            ->assertSessionHasNoErrors();
        $this->assertSame('inactive', DB::table('users')->where('user_id', $this->driver->user_id)->value('status'));
    }

    public function test_driver_cannot_restart_after_a_failed_attempt_until_the_office_replans(): void
    {
        DB::table('deliveries')->where('delivery_id', $this->deliveryId)->update(['status' => 'in_transit', 'started_at' => now(), 'eta_at' => now()->addHour()]);
        $this->actingAs($this->driver)->post(route('driver.fail', $this->deliveryId), ['reason' => 'gate_refused', 'photos' => [$this->photo()]])
            ->assertRedirect(route('driver.index'));
        $this->assertNull(DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('eta_at'));

        $this->actingAs($this->driver)->get(route('driver.show', $this->deliveryId))
            ->assertOk()->assertSee('Wait for the office to plan the next attempt')->assertDontSee(route('driver.start', $this->deliveryId));
        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId))
            ->assertSessionHas('error');
        $this->assertSame('scheduled', DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('status'));

        // The office plans the next attempt: the driver may start again.
        DB::table('delivery_events')->insert(['delivery_id' => $this->deliveryId, 'shipment_id' => $this->shipmentId,
            'type' => 'rescheduled', 'created_at' => now()->addSecond()]);
        $this->actingAs($this->driver)->post(route('driver.start', $this->deliveryId))
            ->assertSessionHas('success');
        $this->assertSame('in_transit', DB::table('deliveries')->where('delivery_id', $this->deliveryId)->value('status'));
    }

    public function test_first_sign_in_asks_the_driver_for_phone_trucking_company_and_plate(): void
    {
        $this->actingAs($this->driver)->get(route('driver.index'))->assertOk()
            ->assertSeeText('Complete your driver details')->assertSee('name="trucking_company"', false);

        // The plate must look like the office delivery form expects.
        $this->actingAs($this->driver)->from(route('driver.index'))->post(route('account.details'), [
            'onboarding' => '1', 'full_name' => 'Juan Driver', 'phone' => '09171230000', 'trucking_company' => 'ABC Trucking', 'plate_no' => '12',
        ])->assertRedirect(route('driver.index'))->assertSessionHasErrors('plate_no', null, 'details');

        $this->actingAs($this->driver)->post(route('account.details'), [
            'onboarding' => '1', 'full_name' => 'Juan Driver', 'phone' => '09171230000', 'trucking_company' => ' ABC  Trucking ', 'plate_no' => 'nbc 4821',
        ])->assertRedirect(route('driver.index'));

        $saved = $this->driver->fresh();
        $this->assertSame('ABC Trucking', $saved->trucking_company);
        $this->assertSame('NBC 4821', $saved->plate_no);
        $this->assertFalse($saved->needsDriverProfile());
        $this->actingAs($saved)->get(route('driver.index'))->assertOk()->assertDontSeeText('Complete your driver details');
        $this->actingAs($saved)->get(route('account'))->assertOk()->assertSee('value="NBC 4821"', false);
    }
}

<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ClientAddressTest.php
 * Feature: Testing - Client delivery addresses
 * Purpose: A client must save a delivery address with a map pin (the popup shows until they do);
 *          addresses belong to the client's own company; one is the default; the last one cannot
 *          be deleted. Company details: contact and phone are saved, name/email go to the office.
 */

namespace Tests\Feature;

use App\Models\ClientAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class ClientAddressTest extends TestCase
{
    use CreatesNotificationTables;

    private User $client;

    private int $clientId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        $this->clientId = DB::table('clients')->insertGetId(['client_name' => 'Batangas Electronics', 'contact_person' => 'Jose', 'email' => 'co@example.com']);
        $this->client = User::query()->findOrFail(DB::table('users')->insertGetId([
            'full_name' => 'Client One', 'email' => 'c1@example.com', 'role' => 'client', 'client_id' => $this->clientId, 'status' => 'active', 'phone' => '639926542124',
        ]));
        DB::table('users')->insert(['full_name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'admin', 'status' => 'active']);
        $this->mock(\App\Services\ActivityLogger::class)->shouldIgnoreMissing();
    }

    private function address(array $override = []): array
    {
        return $override + ['label' => 'Main warehouse', 'house_no' => 'Lot 12', 'street' => 'Industrial Ave.',
            'place' => 'Brgy. Santol, Mataasnakahoy, Batangas', 'lat' => '13.9585000', 'lng' => '121.1090000'];
    }

    public function test_popup_asks_for_an_address_until_one_is_saved(): void
    {
        $this->actingAs($this->client)->get(route('client.profile'))
            ->assertOk()->assertSee('data-required', false)->assertSee('Where should we deliver your cargo?');

        $this->actingAs($this->client)->post(route('client.addresses.save'), $this->address())->assertSessionHasNoErrors();

        $this->actingAs($this->client)->get(route('client.profile'))
            ->assertOk()->assertDontSee('Where should we deliver your cargo?')->assertSee('Main warehouse');
        $this->assertTrue(ClientAddress::query()->sole()->is_default, 'the first address is the default');
    }

    public function test_the_pin_is_required_and_must_be_in_the_philippines(): void
    {
        $this->actingAs($this->client)->post(route('client.addresses.save'), $this->address(['lat' => '', 'lng' => '']))
            ->assertSessionHasErrorsIn('address', ['lat', 'lng']);
        $this->actingAs($this->client)->post(route('client.addresses.save'), $this->address(['lat' => '35.68', 'lng' => '139.69']))
            ->assertSessionHasErrorsIn('address', ['lat', 'lng']);
        $this->assertSame(0, ClientAddress::query()->count());
    }

    public function test_default_moves_and_the_last_address_cannot_be_deleted(): void
    {
        $this->actingAs($this->client)->post(route('client.addresses.save'), $this->address());
        $this->actingAs($this->client)->post(route('client.addresses.save'), $this->address(['label' => 'Calamba plant', 'is_default' => '1']));
        $this->assertSame('Calamba plant', ClientAddress::query()->where('is_default', true)->sole()->label);

        $plant = ClientAddress::query()->where('label', 'Calamba plant')->sole();
        $this->actingAs($this->client)->post(route('client.addresses.delete', $plant->address_id))->assertSessionHasNoErrors();
        $this->assertSame('Main warehouse', ClientAddress::query()->where('is_default', true)->sole()->label, 'the default passes on');

        $last = ClientAddress::query()->sole();
        $this->actingAs($this->client)->post(route('client.addresses.delete', $last->address_id))->assertSessionHasErrorsIn('address', 'address');
        $this->assertSame(1, ClientAddress::query()->count());
    }

    public function test_a_client_cannot_touch_another_companys_address(): void
    {
        $other = DB::table('clients')->insertGetId(['client_name' => 'Other Co']);
        $theirs = ClientAddress::query()->create($this->address(['client_id' => $other, 'is_default' => true]));

        $this->actingAs($this->client)->post(route('client.addresses.save'), $this->address(['address_id' => $theirs->address_id, 'label' => 'Hijack']))->assertNotFound();
        $this->actingAs($this->client)->post(route('client.addresses.delete', $theirs->address_id))->assertNotFound();
        $this->assertSame('Main warehouse', $theirs->refresh()->label);
    }

    public function test_company_contact_and_phone_save_and_name_change_goes_to_the_office(): void
    {
        $this->actingAs($this->client)->post(route('client.profile.company'), [
            'contact_person' => 'Maria Santos', 'address' => '20 Rizal Street, Batangas',
            'requested_name' => 'Batangas Electronics Inc.',
        ])->assertSessionHasNoErrors();

        $company = DB::table('clients')->where('client_id', $this->clientId)->first();
        $this->assertSame('Maria Santos', $company->contact_person);
        $this->assertNull($company->phone, 'the phone is edited in the SMS card only');
        $this->assertSame('Batangas Electronics', $company->client_name, 'the name waits for the office');
        $this->assertDatabaseHas('notifications', ['title' => 'Company details change requested']);
    }

    public function test_company_phone_falls_back_to_the_clients_own_mobile(): void
    {
        $this->actingAs($this->client)->get(route('client.profile'))
            ->assertOk()->assertSee('+63 992 654 2124 (your mobile)');
    }
}

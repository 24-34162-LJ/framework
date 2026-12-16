<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/FormSuggestionTest.php
 * Feature: Testing - Forms
 * Purpose: Tests the database suggestions for free-text form fields: values come from saved records,
 *          most used first, filtered by what was typed; unknown fields and client users are refused.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class FormSuggestionTest extends TestCase
{
    use CreatesNotificationTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createNotificationTables();
        Schema::table('shipments', fn (Blueprint $t) => $t->string('port_of_loading', 100)->nullable());
        $client = DB::table('clients')->insertGetId(['client_name' => 'Acme']);
        foreach (['Shanghai', 'Shanghai', 'Shenzhen', 'Busan', '', null] as $i => $port) {
            DB::table('shipments')->insert(['client_id' => $client, 'reference_no' => 'R'.$i, 'port_of_loading' => $port]);
        }
    }

    private function user(string $role): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['full_name' => ucfirst($role), 'email' => $role.'@example.com', 'role' => $role]));
    }

    public function test_staff_gets_saved_values_most_used_first(): void
    {
        $this->actingAs($this->user('staff'))
            ->getJson(route('form.suggestions', ['field' => 'port_of_loading', 'q' => 'sh']))
            ->assertOk()
            ->assertExactJson(['field' => 'port_of_loading', 'values' => ['Shanghai', 'Shenzhen']]);

        $this->actingAs($this->user('admin'))
            ->getJson(route('form.suggestions', ['field' => 'port_of_loading']))
            ->assertJsonPath('values', ['Shanghai', 'Busan', 'Shenzhen']);
    }

    public function test_unique_check_hides_the_owner_and_ignores_the_record_being_edited(): void
    {
        $staff = $this->user('staff');
        $maria = DB::table('users')->insertGetId(['full_name' => 'Maria Santos', 'email' => 'maria@example.com', 'role' => 'staff']);

        $this->actingAs($staff)->getJson(route('form.check', ['field' => 'user_email', 'value' => ' MARIA@example.com ']))
            ->assertExactJson(['taken' => true]); // never says by whom
        $this->actingAs($staff)->getJson(route('form.check', ['field' => 'user_email', 'value' => 'maria@example.com', 'ignore' => $maria]))
            ->assertExactJson(['taken' => false]);
        $this->actingAs($staff)->getJson(route('form.check', ['field' => 'user_email', 'value' => 'new@example.com']))
            ->assertExactJson(['taken' => false]);
        $this->actingAs($staff)->getJson(route('form.check', ['field' => 'password_hash', 'value' => 'x']))->assertNotFound();
    }

    public function test_phone_check_matches_any_way_the_number_is_typed(): void
    {
        $staff = $this->user('staff');
        $ana = DB::table('users')->insertGetId(['full_name' => 'Ana', 'email' => 'ana@example.com', 'role' => 'staff', 'phone' => '639171234567']);

        foreach (['09171234567', '+63 917 123 4567'] as $typed) {
            $this->actingAs($staff)->getJson(route('form.check', ['field' => 'user_phone', 'value' => $typed]))
                ->assertExactJson(['taken' => true]);
        }
        $this->actingAs($staff)->getJson(route('form.check', ['field' => 'user_phone', 'value' => '09181234567']))->assertExactJson(['taken' => false]);
    }

    public function test_phone_may_only_be_shared_between_a_company_and_its_own_client_users(): void
    {
        $acme = DB::table('clients')->where('client_name', 'Acme')->value('client_id');
        $other = DB::table('clients')->insertGetId(['client_name' => 'Bolt']);
        $admin = DB::table('users')->insertGetId(['full_name' => 'Admin', 'email' => 'a@example.com', 'role' => 'admin', 'phone' => '639945918580']);
        DB::table('users')->insert(['full_name' => 'Acme User', 'email' => 'u@example.com', 'role' => 'client', 'client_id' => $acme, 'phone' => '639171112222']);

        // The admin's number can't be used by a client company (the case in the screenshot)
        $this->assertSame(sprintf('USR-%04d', $admin), \App\Rules\UniquePhone::owner('+639945918580', null, $other, $other)['record']);
        // Acme may use the number of its own client user, Bolt may not
        $this->assertNull(\App\Rules\UniquePhone::owner('09171112222', null, $acme, $acme));
        $this->assertNotNull(\App\Rules\UniquePhone::owner('09171112222', null, $other, $other));
        // Editing the admin with their own number is fine
        $this->assertNull(\App\Rules\UniquePhone::owner('09945918580', $admin));
    }

    public function test_email_suggests_saved_addresses_then_completes_domains(): void
    {
        $staff = $this->user('staff'); // staff@example.com
        DB::table('users')->insert([['full_name' => 'A', 'email' => 'ana@gmail.com', 'role' => 'staff'], ['full_name' => 'B', 'email' => 'ben@gmail.com', 'role' => 'staff']]);
        DB::table('clients')->insert(['client_name' => 'Bolt', 'email' => 'sales@yahoo.com']);

        $this->actingAs($staff)->getJson(route('form.suggestions', ['field' => 'email', 'q' => 'an']))
            ->assertJsonPath('values', ['ana@gmail.com']);
        $this->actingAs($staff)->getJson(route('form.suggestions', ['field' => 'email', 'q' => 'maria@']))
            ->assertJsonPath('values', ['maria@gmail.com', 'maria@example.com', 'maria@yahoo.com']);
        $this->actingAs($staff)->getJson(route('form.suggestions', ['field' => 'email', 'q' => 'maria@ya']))
            ->assertJsonPath('values', ['maria@yahoo.com']);
    }

    public function test_unknown_field_and_client_users_are_refused(): void
    {
        $staff = $this->user('staff');
        $this->actingAs($staff)->getJson(route('form.suggestions', ['field' => 'password_hash']))->assertNotFound();
        $this->actingAs($this->user('client'))->getJson(route('form.suggestions', ['field' => 'port_of_loading']))->assertForbidden();
    }
}

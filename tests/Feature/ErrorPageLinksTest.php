<?php

/*
 * FILE PURPOSE
 * File   : tests/Feature/ErrorPageLinksTest.php
 * Feature: Testing - Error pages
 * Purpose: A signed-out visitor on an error page is offered "Sign in", not "Go to my dashboard"
 *          (which only led to the sign-in page anyway); a signed-in user still gets the dashboard.
 */

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ErrorPageLinksTest extends TestCase
{
    public function test_a_guest_is_offered_sign_in(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound()
            ->assertSee('Sign in')->assertDontSee('Go to my dashboard');
    }

    public function test_a_signed_in_user_is_offered_the_dashboard(): void
    {
        $user = new User(['full_name' => 'Admin', 'email' => 'a@example.test', 'role' => 'admin', 'status' => 'active']);
        $user->user_id = 1;

        $this->actingAs($user)->get('/this-page-does-not-exist')->assertNotFound()
            ->assertSee('Go to my dashboard');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesNotificationTables;
use Tests\TestCase;

class UserListPagingTest extends TestCase
{
    use CreatesNotificationTables;

    public function test_users_are_paged_filtered_and_searchable(): void
    {
        $this->createNotificationTables();
        for ($i = 1; $i <= 45; $i++) {
            DB::table('users')->insert(['full_name' => "Person $i", 'email' => "p$i@example.com", 'role' => $i === 1 ? 'admin' : 'staff', 'status' => 'active']);
        }
        $this->actingAs(User::query()->findOrFail(1));

        $this->get('/admin/users')->assertOk()->assertSee('p20@example.com')->assertDontSee('data-email="p21@example.com"', false);
        $this->get('/admin/users?page=3')->assertOk()->assertSee('data-email="p45@example.com"', false);
        $this->get('/admin/users?q=USR-0033')->assertOk()->assertSee('data-email="p33@example.com"', false)->assertDontSee('data-email="p34@example.com"', false);
        $this->get('/admin/users?role=admin')->assertOk()->assertSee('data-email="p1@example.com"', false)->assertDontSee('data-email="p2@example.com"', false);
        $this->get('/admin/users?user=40')->assertOk()->assertSee('data-email="p40@example.com"', false);
        $this->get('/admin/users?q=nobody')->assertOk()->assertSee('No users match your filters');
    }
}

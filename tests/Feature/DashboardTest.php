<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_sign_in_page(): void
    {
        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
    }

    public function test_signed_in_users_see_their_name_and_a_sign_out_button(): void
    {
        $user = User::factory()->create(['name' => 'Thandi Mokoena']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Welcome, Thandi Mokoena');
        $response->assertSee('action="'.route('logout').'"', false);
    }
}

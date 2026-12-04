<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_get_one_sign_in_and_no_registration_link(): void
    {
        $page = $this->get('/')->assertOk()
            ->assertSee('Case Management System')
            ->assertSee('Sign in to continue')
            ->assertSee('No account? Ask the system administrator.')
            ->assertSee('How a criminal file moves');
        $this->assertStringNotContainsString('href="' . route('register') . '"', $page->getContent());
    }

    public function test_signed_in_users_go_to_their_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Signed in as')->assertSee($user->name)
            ->assertDontSee('Sign in to continue');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Times are saved in world time (UTC) but shown in Kiribati time, 12 hours ahead. */
class KiribatiTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_greeting_follows_kiribati_time(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $user = User::factory()->create()->assignRole('user');

        // 4:50 am world time is 4:50 pm in Kiribati.
        $this->travelTo(Carbon::parse('2026-12-09 04:50', 'UTC'));
        $this->actingAs($user)->get('/home')->assertOk()->assertSee('Good afternoon')->assertDontSee('Good morning');

        // 8:00 pm world time is already 8:00 am the next day in Kiribati.
        $this->travelTo(Carbon::parse('2026-12-09 20:00', 'UTC'));
        $this->actingAs($user)->get('/home')->assertSee('Good morning')->assertSee('Thursday, 10 December 2026');
    }
}

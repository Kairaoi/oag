<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The dashboard tells the DPP and administrator when the server's database is behind the code. */
class DatabaseStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dpp_and_administrator_see_whether_the_database_is_up_to_date(): void
    {
        $this->seed(RoleSeeder::class);
        $home = fn (string $role) => $this->actingAs(User::factory()->create()->assignRole($role))->get(route('home'))->assertOk();

        $home('dpp')->assertSee('Database is up to date')->assertDontSee('Database needs an update');
        $home('registrar')->assertDontSee('Database is up to date');

        $name = '2026_12_08_000100_add_appeal_deadline_and_new_trial';
        $this->assertSame(1, DB::table('migrations')->where('migration', $name)->delete());
        foreach (['dpp', 'super_admin'] as $role) {
            $home($role)->assertSee('Database needs an update')->assertSee($name)->assertDontSee('Database is up to date');
        }
        foreach (['registrar', 'ag', 'user'] as $role) {
            $home($role)->assertDontSee('Database needs an update');
        }
    }
}

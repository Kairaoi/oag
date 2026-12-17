<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The guide to how a criminal case moves, with who does each step taken from the Permissions settings. */
class CrimeGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_criminal_staff_see_the_guide_with_the_current_roles(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $lawyer = User::factory()->create()->assignRole('user');

        $this->actingAs($lawyer)->get('/home')->assertSee(route('crime.guide'))->assertSee('Criminal guide')->assertSee(route('crime.reports.index'))->assertSee('Criminal reports');
        $this->actingAs($lawyer)->get(route('crime.guide'))->assertOk()
            ->assertSee('How a criminal case moves')
            ->assertSeeInOrder(['Register', 'Registrar', 'Allocate', 'DPP', 'Accept', 'The lawyer on the case', 'AG review', 'Attorney General'])
            ->assertSee(config('crime.appeal_days') . ' days');

        // Moving a step on the Permissions page changes the guide.
        Role::findByName('dpp')->givePermissionTo('Create:Case');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->get(route('crime.guide'))->assertSeeInOrder(['Register', 'DPP or Registrar', 'Allocate']);
    }

    public function test_people_without_criminal_access_cannot_open_it(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $staff = User::factory()->create()->assignRole('staff');
        $this->actingAs($staff)->get('/home')->assertOk()->assertDontSee('Criminal guide')->assertDontSee('Criminal reports');
        $this->actingAs($staff)->get(route('crime.guide'))->assertForbidden();
    }
}

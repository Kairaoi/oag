<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_sysadmin_sees_users_roles_and_permissions_in_the_menu(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $sysadmin = User::factory()->create()->assignRole('super_admin');

        $this->actingAs($sysadmin)->get('/admin')
            ->assertOk()
            ->assertSee('Access Control')
            ->assertSee(route('filament.admin.resources.users.index'), false)
            ->assertSee(route('filament.admin.resources.shield.roles.index'), false)
            ->assertSee(route('filament.admin.resources.permissions.index'), false);

        $this->actingAs($sysadmin)->get(route('filament.admin.resources.users.index'))->assertOk();
        $this->actingAs($sysadmin)->get(route('filament.admin.resources.shield.roles.index'))->assertOk();
        $this->actingAs($sysadmin)->get(route('filament.admin.resources.permissions.index'))->assertOk();
    }

    public function test_non_sysadmin_cannot_enter_the_panel(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $hod = User::factory()->create()->assignRole('dpp');

        $this->actingAs($hod)->get('/admin')->assertForbidden();
        $this->actingAs($hod)->get(route('filament.admin.resources.users.index'))->assertForbidden();
    }
}

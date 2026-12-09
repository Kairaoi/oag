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

    public function test_roles_and_permissions_are_plain_and_read_only(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        \Spatie\Permission\Models\Role::findOrCreate('cm.dpp');
        User::factory()->create(['name' => 'Dee Pee'])->assignRole('dpp');
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));

        $this->get('/admin/shield/roles')->assertOk()->assertSeeInOrder(['Lawyer', 'Registrar', 'Gives cases to lawyers', 'Dee Pee', 'Attorney General'])
            ->assertDontSee('cm.dpp')->assertDontSee('New role');
        $dpp = \Spatie\Permission\Models\Role::findByName('dpp');
        $this->get("/admin/shield/roles/{$dpp->id}/edit")->assertNotFound();
        $this->get('/admin/shield/roles/create')->assertNotFound();

        $this->get('/admin/permissions')->assertOk()->assertSeeInOrder(['Register a new case', 'Registrar', 'Change the lawyer on a case', 'DPP', 'Close a finished case'])
            ->assertDontSee('Create:Case')->assertDontSee('create_role');
        // Every step named on the page is a real permission.
        $steps = array_keys(\App\Filament\Resources\PermissionResource::STEPS);
        $this->assertSame(count($steps), \Spatie\Permission\Models\Permission::whereIn('name', $steps)->count());
    }

    public function test_non_sysadmin_cannot_enter_the_panel(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $hod = User::factory()->create()->assignRole('dpp');

        $this->actingAs($hod)->get('/admin')->assertForbidden();
        $this->actingAs($hod)->get(route('filament.admin.resources.users.index'))->assertForbidden();
    }
}

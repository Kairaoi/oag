<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_sysadmin_sees_users_roles_and_permissions_in_the_menu(): void
    {
        Role::firstOrCreate(['name' => 'cm.sysadmin', 'guard_name' => 'web']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $sysadmin = User::factory()->create()->assignRole('cm.sysadmin');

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
        Role::firstOrCreate(['name' => 'cm.admin', 'guard_name' => 'web']);
        $hod = User::factory()->create()->assignRole('cm.admin');

        $this->actingAs($hod)->get('/admin')->assertForbidden();
        $this->actingAs($hod)->get(route('filament.admin.resources.users.index'))->assertForbidden();
    }
}

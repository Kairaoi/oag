<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_seeded_admin_can_reach_the_admin_panel_and_others_cannot(): void
    {
        $this->seed(UserSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $panel = Filament::getPanel('admin');

        $admin = User::where('email', 'adminuser@example.com')->firstOrFail();
        $this->assertTrue($admin->hasRole('cm.sysadmin'));
        $this->assertTrue($admin->canAccessPanel($panel));
        // Still keeps the case-management roles it had before.
        $this->assertTrue($admin->hasAllRoles(['cm.admin', 'cm.user']));

        // The admin panel's permissions exist, so the Roles page can grant them.
        foreach (['view_any_user', 'create_user', 'view_any_role', 'update_role', 'view_any_permission', 'force_delete_any_permission'] as $permission) {
            $this->assertDatabaseHas('permissions', ['name' => $permission, 'guard_name' => 'web']);
        }

        $dpp = User::where('email', 'dpp@example.com')->firstOrFail();
        $this->assertSame('DPP', $dpp->name);
        $this->assertTrue($dpp->hasRole('cm.admin'));
        $this->assertNull(User::where('email', 'adminassistant@example.com')->first());

        // The Deputy DPP holds the allocation role, and can't reach /admin.
        $deputy = User::where('email', 'deputydpp@example.com')->firstOrFail();
        $this->assertSame('Deputy DPP', $deputy->name);
        $this->assertTrue($deputy->hasRole('cm.allocator'));
        $this->assertFalse($deputy->canAccessPanel($panel));

        foreach (['dpp@example.com', 'agreviewer@example.com', 'lawyer1@example.com', 'lawyer2@example.com'] as $email) {
            $this->assertFalse(User::where('email', $email)->firstOrFail()->canAccessPanel($panel), "$email should not reach /admin");
        }
    }
}

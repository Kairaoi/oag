<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_admin_can_reach_the_admin_panel_and_others_cannot(): void
    {
        $this->seed([\Database\Seeders\RoleSeeder::class, UserSeeder::class]);

        $panel = Filament::getPanel('admin');

        $admin = User::where('email', 'adminuser@example.com')->firstOrFail();
        $this->assertTrue($admin->hasRole('super_admin'));
        $this->assertTrue($admin->canAccessPanel($panel));
        $this->assertTrue($admin->hasRole('user'));

        // The admin panel's permissions exist, so the Roles page can grant them.
        foreach (['view_any_user', 'create_user', 'view_any_role', 'update_role', 'view_any_permission', 'force_delete_any_permission'] as $permission) {
            $this->assertDatabaseHas('permissions', ['name' => $permission, 'guard_name' => 'web']);
        }

        $dpp = User::where('email', 'dpp@example.com')->firstOrFail();
        $this->assertSame('DPP', $dpp->name);
        $this->assertTrue($dpp->hasRole('dpp'));
        $this->assertNull(User::where('email', 'adminassistant@example.com')->first());

        $this->assertTrue($dpp->can('Allocate:Case'));
        $this->assertTrue($dpp->can('Review:Case'));
        $this->assertTrue($dpp->can('Close:Case'));

        // DPP and Deputy DPP are one person: one DPP login, no separate
        // allocation account.
        $this->assertNull(User::where('email', 'deputydpp@example.com')->first());
        $this->assertNull(User::where('email', 'allocator@example.com')->first());

        // The Registrar is also the law clerk: one login doing all registry work.
        $registrar = User::where('email', 'lawyer1@example.com')->firstOrFail();
        $this->assertTrue($registrar->hasRole('registrar'));
        foreach (['Create:Case', 'FileCourtCase:Case', 'RecordClosure:Case', 'ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case', 'RecordCourtNotice:Case'] as $permission) {
            $this->assertTrue($registrar->can($permission), "Registrar should hold $permission");
        }
        $this->assertNull(User::where('email', 'lawclerk@example.com')->first());
        $this->assertFalse(\Spatie\Permission\Models\Role::where('name', 'law_clerk')->exists());

        foreach (['dpp@example.com', 'agreviewer@example.com', 'lawyer1@example.com', 'lawyer2@example.com'] as $email) {
            $this->assertFalse(User::where('email', $email)->firstOrFail()->canAccessPanel($panel), "$email should not reach /admin");
        }
    }
}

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

        foreach (['adminassistant@example.com', 'agreviewer@example.com', 'lawyer1@example.com', 'lawyer2@example.com'] as $email) {
            $this->assertFalse(User::where('email', $email)->firstOrFail()->canAccessPanel($panel), "$email should not reach /admin");
        }
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSecurity;
use App\Models\User;
use App\Support\Mfa;
use App\Support\SecuritySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The administrator changes the sign-in rules on the screen. */
class SecuritySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_changes_the_sign_in_rules(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $admin = User::factory()->create(['name' => 'The Admin'])->assignRole('super_admin');
        $dpp = User::factory()->create()->assignRole('dpp');
        $this->actingAs($dpp)->get('/admin/security')->assertForbidden();
        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertSee('Safest.');
        $page = fn () => Livewire::test(ManageSecurity::class);

        $page()->fillForm(['setup_code' => false])->assertSee('Not safe')->mountAction('save')->assertSee('Turn off the setup code?')->callMountedAction()->assertHasNoErrors();
        $this->assertFalse(Mfa::needsSetupCode());
        $page()->fillForm(['password_minutes' => 525600])->callAction('save');
        $this->assertSame(525600, SecuritySettings::passwordMinutes());
        $this->assertFalse(Mfa::needsSetupCode());

        Mfa::requireSetup($dpp);
        $page()->fillForm(['setup_code' => true])->callAction('save')->assertNotified('1 waiting for setup need a setup code');
        $this->assertTrue(Mfa::needsSetupCode());
        $page()->callAction('save'); // nothing changed, nothing sent
        $page()->fillForm(['password_minutes' => 7])->callAction('save')->assertHasFormErrors(['password_minutes']);

        $this->assertSame(3, $dpp->notifications()->count());
        $this->assertCount(3, SecuritySettings::history());
        $this->assertTrue(SecuritySettings::history()->contains('what', 'Passwords run out: was never, now once a year'));
        $this->assertCount(0, \App\Support\CaseSteps::history());
        $page()->mountAction('history')->assertSee('Setup code to connect a phone: turned off');
    }

    public function test_without_the_table_the_defaults_apply(): void
    {
        \DB::shouldReceive('table')->andThrow(new \RuntimeException('no table'));
        $this->assertTrue(SecuritySettings::setupCode());
        $this->assertSame(0, SecuritySettings::passwordMinutes());
    }

    public function test_the_admin_can_stop_asking_for_a_new_password_at_the_first_sign_in(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $admin = User::factory()->create()->assignRole('super_admin');
        $lawyer = User::factory()->create()->assignRole('user');
        $lawyer->mustChangePassword();
        $this->assertTrue(SecuritySettings::newPasswordFirst());
        $this->actingAs($lawyer)->get('/home')->assertRedirect(route('own-password'));

        $this->actingAs($admin);
        Livewire::test(ManageSecurity::class)->fillForm(['new_password' => false])->assertSee('Not safe: people may keep the password')
            ->mountAction('save')->assertSee('Stop asking for a new password?')->callMountedAction()->assertHasNoErrors();
        $this->assertFalse(SecuritySettings::newPasswordFirst());
        $this->assertTrue(SecuritySettings::history()->contains('what', 'Choose a new password at the first sign-in: turned off'));
        $this->actingAs($lawyer)->get('/home')->assertOk();

        // Turned on again, the people who never chose their own are asked again.
        $this->actingAs($admin);
        Livewire::test(ManageSecurity::class)->fillForm(['new_password' => true])->callAction('save');
        $this->actingAs($lawyer)->get('/home')->assertRedirect(route('own-password'));
    }
}

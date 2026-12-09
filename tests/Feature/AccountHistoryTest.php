<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use App\Notifications\AccountChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Every change to an account is in the Users history; changes to an administrator also alert the others and the AG. */
class AccountHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $otherAdmin;

    private User $ag;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::factory()->create(['name' => 'First Admin'])->assignRole('super_admin');
        $this->otherAdmin = User::factory()->create(['name' => 'Second Admin'])->assignRole('super_admin');
        $this->ag = User::factory()->create(['name' => 'The AG'])->assignRole('ag');
        $this->lawyer = User::factory()->create(['name' => 'Tebano'])->assignRole('user');
        $this->actingAs($this->admin);
    }

    private function messages(User $user, bool $unreadOnly = false): array
    {
        return ($unreadOnly ? $user->unreadNotifications() : $user->notifications())->where('type', AccountChanged::class)->get()->pluck('data.what')->all();
    }

    public function test_a_change_to_staff_is_filed_for_every_administrator_without_an_alert(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->lawyer->getRouteKey()])->callAction('block');

        $this->assertSame(['Blocked sign-in for Tebano'], $this->messages($this->otherAdmin));
        $this->assertSame([], $this->messages($this->otherAdmin, unreadOnly: true));
        $this->assertSame([], $this->messages($this->ag));
    }

    public function test_a_change_to_an_administrator_alerts_the_others_and_the_ag(): void
    {
        $adminRole = Role::findByName('super_admin', 'web')->id;
        $lawyerRole = Role::findByName('user', 'web')->id;
        $third = User::factory()->create()->assignRole('super_admin');

        Livewire::test(EditUser::class, ['record' => $this->otherAdmin->getRouteKey()])
            ->fillForm(['roles' => [$lawyerRole], 'password' => 'a fresh start 42'])->call('save')->assertHasNoFormErrors();

        $what = 'Changed Second Admin: given Lawyer; Administrator taken away; new password set';
        $this->assertSame([$what], $this->messages($third, unreadOnly: true));
        $this->assertSame([$what], $this->messages($this->ag, unreadOnly: true));
        // The person who made the change is not alerted by it.
        $this->assertSame([$what], $this->messages($this->admin));
        $this->assertSame([], $this->messages($this->admin, unreadOnly: true));
    }

    public function test_mfa_changes_and_new_users_are_in_the_history(): void
    {
        Livewire::test(ListUsers::class)->callTableAction('mfaOn', $this->otherAdmin);
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'New Person', 'email' => 'new@example.com', 'password' => 'a fresh start 42', 'roles' => [Role::findByName('registrar', 'web')->id], 'mfa_on' => false])
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame(['Turned on MFA for Second Admin'], $this->messages($this->ag, unreadOnly: true));
        Livewire::test(ListUsers::class)->mountAction('history')
            ->assertSee('Added New Person (new@example.com) as Registrar')
            ->assertSee('Turned on MFA for Second Admin')
            ->assertSee('by First Admin');
    }

    public function test_the_server_command_always_alerts(): void
    {
        auth()->logout();
        $this->artisan('mfa:off', ['email' => $this->lawyer->email])->assertSuccessful();

        $this->assertSame(['Turned off MFA for Tebano with the mfa:off command'], $this->messages($this->ag, unreadOnly: true));
        $this->assertSame('A command on the server', $this->admin->unreadNotifications()->first()->data['by']);
    }

    public function test_a_deleted_account_stays_in_the_history(): void
    {
        $mistake = User::factory()->create(['name' => 'Typo Name', 'email' => 'typo@example.com']);

        Livewire::test(EditUser::class, ['record' => $mistake->getRouteKey()])->callAction('delete');

        $this->assertModelMissing($mistake);
        $this->assertSame(['Deleted Typo Name (typo@example.com)'], $this->messages($this->otherAdmin));
    }

    public function test_the_last_administrator_who_can_sign_in_cannot_be_blocked_or_deleted(): void
    {
        $this->otherAdmin->setBlocked(true);
        $this->assertTrue($this->admin->fresh()->isLastAdmin());

        try {
            $this->admin->fresh()->setBlocked(true);
            $this->fail('The last administrator was blocked.');
        } catch (\DomainException $e) {
            $this->assertSame(User::LAST_ADMIN, $e->getMessage());
        }
        $this->expectExceptionMessage(User::LAST_ADMIN);
        $this->admin->fresh()->delete();
    }

    public function test_with_two_administrators_either_can_be_blocked(): void
    {
        $this->assertFalse($this->admin->isLastAdmin());
        $this->otherAdmin->setBlocked(true);
        $this->assertNotNull($this->otherAdmin->fresh()->blocked_at);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The administrator stops someone signing in, for example when they leave the office. */
class BlockSignInTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole('super_admin');
        $this->lawyer = User::factory()->create(['name' => 'Leaving Lawyer'])->assignRole('user');
    }

    private function signIn(User $user): void
    {
        auth()->forgetGuards();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'a-test-password'])->assertRedirect('/home');
        auth()->forgetGuards();
    }

    public function test_the_admin_blocks_and_unblocks(): void
    {
        $this->actingAs($this->admin);
        $page = fn (User $user) => Livewire::test(EditUser::class, ['record' => $user->id]);
        $page($this->admin)->assertActionHidden('block')->assertActionHidden('unblock');
        $page($this->lawyer)->assertActionHidden('unblock')->callAction('block')->assertSee('Blocked since')->assertActionHidden('block')->assertActionVisible('unblock');
        $this->assertTrue($this->lawyer->fresh()->blocked_at !== null && $this->lawyer->fresh()->hasRole('user'));
        Livewire::test(ListUsers::class)->set('activeTab', 'blocked')->assertCanSeeTableRecords([$this->lawyer])->assertCanNotSeeTableRecords([$this->admin]);
        $page($this->lawyer)->callAction('unblock');
        $this->assertNull($this->lawyer->fresh()->blocked_at);
    }

    public function test_someone_blocked_is_signed_out_and_cannot_come_back(): void
    {
        $this->signIn($this->lawyer);
        $this->get('/home')->assertOk();
        $this->lawyer->setBlocked(true);
        auth()->forgetGuards();
        $this->get('/home')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->signIn($this->lawyer);
        $this->followingRedirects()->get('/home')->assertSee('This account is blocked');
        $this->assertGuest();
        $this->signIn($this->lawyer);
        $this->getJson(route('crime.criminalCase.datatables'))->assertForbidden();
        $this->assertGuest();

        $this->lawyer->setBlocked(false);
        $this->signIn($this->lawyer);
        $this->get('/home')->assertOk();
    }

    public function test_someone_blocked_gets_no_messages_and_no_new_cases(): void
    {
        $sent = 0;
        \Event::listen(\Illuminate\Notifications\Events\NotificationSent::class, function () use (&$sent) { $sent++; });
        $this->lawyer->notify(new ResetPassword('x'));
        $this->assertSame(1, $sent);
        $this->lawyer->setBlocked(true);
        $this->lawyer->notify(new ResetPassword('x'));
        $this->assertSame(1, $sent);

        $this->assertSame('Leaving Lawyer (blocked)', app(\App\Repositories\Oag\Crime\UserRepository::class)->pluck()[$this->lawyer->id]);
        $rule = fn () => validator(['id' => $this->lawyer->id], ['id' => 'exists:users,id,blocked_at,NULL'])->passes();
        $this->assertFalse($rule());
        $this->lawyer->setBlocked(false);
        $this->assertTrue($rule());
    }
}

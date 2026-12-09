<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

/** Nobody keeps a password that someone else knows. */
class OwnPasswordTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->lawyer = User::factory()->create(['name' => 'Mere Tebao', 'password' => Hash::make('Password123!')])->assignRole('user');
    }

    private function signIn(string $password): void
    {
        $this->flushSession();
        auth()->forgetGuards();
        $this->post(route('login'), ['email' => $this->lawyer->email, 'password' => $password])->assertRedirect('/home');
        auth()->forgetGuards();
    }

    private function choose(string $password, ?string $again = null)
    {
        return $this->post(route('own-password.save'), ['password' => $password, 'password_confirmation' => $again ?? $password]);
    }

    public function test_the_practice_password_must_be_changed_at_sign_in(): void
    {
        $this->signIn('Password123!');
        $this->get('/home')->assertRedirect(route('own-password'));
        $this->getJson(route('crime.criminalCase.datatables'))->assertForbidden();
        $this->get(route('own-password'))->assertOk()->assertSee('Choose your own password');

        foreach (['Password123!', 'password-123', 'short', 'Mere Tebao', 'Administrator'] as $bad) {
            $this->choose($bad)->assertSessionHasErrors('password');
        }
        $this->choose('three canoes sailing', 'something else')->assertSessionHasErrors('password');
        $this->choose('three canoes sailing')->assertRedirect(url('/home'));
        auth()->forgetGuards();
        $this->get('/home')->assertOk();
        $this->get(route('own-password'))->assertRedirect('/home');

        $this->signIn('three canoes sailing');
        $this->get('/home')->assertOk();
    }

    public function test_a_practice_computer_may_keep_the_practice_password(): void
    {
        config(['auth.practice_passwords' => true]);
        $this->lawyer->mustChangePassword();
        $this->signIn('Password123!');
        $this->get('/home')->assertOk();
    }

    public function test_a_password_set_by_the_admin_ends_old_sign_ins_and_must_be_changed(): void
    {
        $this->lawyer->setOwnPassword('three canoes sailing');
        $this->signIn('three canoes sailing');
        $this->get('/home')->assertOk();
        $stranger = session()->all();

        $this->flushSession();
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));
        $page = fn () => Livewire::test(EditUser::class, ['record' => $this->lawyer->id]);
        $page()->fillForm(['name' => 'Mere T'])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->lawyer->fresh()->must_change_password);
        $page()->fillForm(['password' => 'Password123!'])->call('save')->assertHasFormErrors(['password']);
        $page()->fillForm(['password' => 'from the admin'])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($this->lawyer->fresh()->must_change_password);

        // The sign-in made with the old password no longer works.
        $this->flushSession();
        auth()->forgetGuards();
        $this->withSession($stranger)->get('/home')->assertRedirect(route('login'));

        $this->signIn('from the admin');
        $this->get('/home')->assertRedirect(route('own-password'));
    }

    public function test_the_password_reset_email_refuses_known_passwords(): void
    {
        $this->lawyer->mustChangePassword();
        $reset = fn (string $password) => $this->post(route('password.update'), ['token' => Password::createToken($this->lawyer), 'email' => $this->lawyer->email, 'password' => $password, 'password_confirmation' => $password]);
        $reset('Password123!')->assertSessionHasErrors('password');
        $reset('three canoes sailing')->assertRedirect('/home');
        $this->assertFalse($this->lawyer->fresh()->must_change_password);
    }
}

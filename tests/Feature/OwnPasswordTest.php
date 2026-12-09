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
        $this->get(route('own-password'))->assertOk()->assertSee('The password you have now');

        $this->signIn('three canoes sailing');
        $this->get('/home')->assertOk();
    }

    public function test_a_password_runs_out_and_is_asked_for_at_the_next_sign_in(): void
    {
        config(['auth.password_expires_minutes' => 30, 'auth.practice_passwords' => true]);
        // An account from before: the time starts at the first sign-in.
        \DB::table('users')->where('id', $this->lawyer->id)->update(['password_changed_at' => null]);
        $this->signIn('Password123!');
        $this->get('/home')->assertOk()->assertDontSee('Your password runs out');
        $this->travel(16)->minutes();
        auth()->forgetGuards();
        $this->get('/home')->assertOk()->assertSee('Your password runs out');

        // Nobody is stopped in the middle of their work.
        $this->travel(15)->minutes();
        auth()->forgetGuards();
        $this->get('/home')->assertOk()->assertSee('Your password has run out');
        $this->signIn('Password123!');
        $this->get('/home')->assertRedirect(route('own-password'));
        $this->get(route('own-password'))->assertOk()->assertSee('your password has run out');
        $this->choose('Password123!')->assertSessionHasErrors('password');
        $this->choose('three canoes sailing')->assertRedirect(url('/home'));
        auth()->forgetGuards();
        $this->get('/home')->assertOk()->assertDontSee('run out');

        // Off: it lasts for ever.
        config(['auth.password_expires_minutes' => 0]);
        $this->travel(3)->years();
        $this->signIn('three canoes sailing');
        $this->get('/home')->assertOk()->assertDontSee('run out')->assertSee('Change password');
    }

    public function test_anyone_can_change_their_password_with_the_one_they_have(): void
    {
        $this->lawyer->setOwnPassword('three canoes sailing');
        $this->signIn('three canoes sailing');
        $new = ['password' => 'four coconuts falling', 'password_confirmation' => 'four coconuts falling'];
        $this->post(route('own-password.save'), $new)->assertSessionHasErrors('current_password');
        $this->post(route('own-password.save'), $new + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post(route('own-password.save'), $new + ['current_password' => 'three canoes sailing'])->assertRedirect(url('/home'));
        $this->assertTrue(Hash::check('four coconuts falling', $this->lawyer->fresh()->password));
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

    public function test_a_password_found_in_a_data_leak_is_refused(): void
    {
        config(['auth.check_leaked_passwords' => true]);
        $leaked = strtoupper(sha1('Sunny lagoon 2024'));
        \Illuminate\Support\Facades\Http::fake(['api.pwnedpasswords.com/range/*' => \Illuminate\Support\Facades\Http::response(substr($leaked, 5) . ":42\r\nAAAAABBBBBCCCCCDDDDDEEEEEFFFFF00000:1")]);
        $reset = fn (string $password) => $this->post(route('password.update'), ['token' => Password::createToken($this->lawyer), 'email' => $this->lawyer->email, 'password' => $password, 'password_confirmation' => $password]);

        $reset('Sunny lagoon 2024')->assertSessionHasErrors(['password' => 'This password has appeared in a data leak, so others may know it. Please choose a different one.']);
        // Only the first 5 characters of the hash are sent, never the password.
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->url() === 'https://api.pwnedpasswords.com/range/' . substr($leaked, 0, 5));

        $reset('three canoes sailing')->assertRedirect('/home');
    }

    public function test_a_password_is_accepted_when_the_leak_list_cannot_be_reached(): void
    {
        config(['auth.check_leaked_passwords' => true]);
        \Illuminate\Support\Facades\Http::fake(['api.pwnedpasswords.com/*' => \Illuminate\Support\Facades\Http::response('', 503)]);

        $this->post(route('password.update'), ['token' => Password::createToken($this->lawyer), 'email' => $this->lawyer->email, 'password' => 'three canoes sailing', 'password_confirmation' => 'three canoes sailing'])->assertRedirect('/home');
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

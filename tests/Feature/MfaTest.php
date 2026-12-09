<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use App\Support\Mfa;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Livewire\Livewire;
use Tests\TestCase;

/** Sign-in codes from an authenticator app, switched on and off by the administrator. */
class MfaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $lawyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->admin = User::factory()->create()->assignRole('super_admin');
        $this->lawyer = User::factory()->create()->assignRole('user');
    }

    private function signIn(User $user): void
    {
        $this->flushSession();
        auth()->forgetGuards();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'a-test-password'])->assertRedirect('/home');
        auth()->forgetGuards();
    }

    /** Signs in and sets up the app; returns the backup codes. */
    private function setUpMfa(User $user): array
    {
        $setup = Mfa::requireSetup($user);
        $this->signIn($user);
        $this->get('/home')->assertRedirect(route('mfa.setup'));
        $this->get(route('mfa.setup'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('otpauth://totp/', false);
        $secret = Crypt::decryptString(session('mfa_pending'));
        $this->post(route('mfa.confirm'), ['code' => Totp::codeAt($secret, Totp::currentStep() - 5), 'setup_code' => $setup])->assertSessionHasErrors('code');
        $this->post(route('mfa.confirm'), ['code' => Totp::codeAt($secret, Totp::currentStep()), 'setup_code' => strtoupper($setup)])->assertRedirect(route('mfa.codes'));
        auth()->forgetGuards();
        $codes = Crypt::decrypt(session('mfa_new_codes'));
        $this->get(route('mfa.codes'))->assertOk()->assertSee($codes[0])->assertSee($codes[7]);
        $this->post(route('mfa.codes.saved'))->assertRedirect(url('/home'));
        $this->get('/home')->assertOk();

        return $codes;
    }

    /** Forgot password changes only the password: the phone code is still asked for. */
    public function test_a_password_reset_still_needs_the_phone(): void
    {
        $this->setUpMfa($this->lawyer);
        $this->flushSession();
        auth()->forgetGuards();

        $this->post(route('password.update'), ['token' => \Illuminate\Support\Facades\Password::createToken($this->lawyer), 'email' => $this->lawyer->email, 'password' => 'three canoes sailing', 'password_confirmation' => 'three canoes sailing'])->assertRedirect('/home');
        $this->get('/home')->assertRedirect(route('mfa.challenge'));
        $this->assertSame(Mfa::ON, Mfa::state($this->lawyer->fresh()));
    }

    private function code(User $user): string
    {
        return Totp::codeAt($user->fresh()->mfa_secret, Totp::currentStep());
    }

    public function test_codes_match_the_standard(): void
    {
        // RFC 6238 appendix B, SHA-1, last six digits.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 20000000000 => '353130'] as $time => $code) {
            $this->assertSame($code, Totp::codeAt($secret, intdiv($time, 30)));
        }
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::newSecret());
    }

    public function test_it_is_off_until_the_admin_turns_it_on(): void
    {
        $this->signIn($this->lawyer);
        $this->get('/home')->assertOk();
        $this->get(route('mfa.setup'))->assertRedirect('/home');

        // Turned on while signed in: nothing opens until it is set up.
        Mfa::requireSetup($this->lawyer);
        auth()->forgetGuards();
        $this->get(route('crime.criminalCase.index'))->assertRedirect(route('mfa.setup'));
        $this->getJson(route('crime.criminalCase.datatables'))->assertForbidden();
        $this->post(route('notifications.readAll'))->assertRedirect(route('mfa.setup'));
        $this->get(route('mfa.codes'))->assertRedirect('/home');
        $this->get(route('mfa.challenge'))->assertRedirect('/home');
        $this->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_a_code_is_needed_at_each_sign_in_and_works_once(): void
    {
        $this->freezeTime();
        $backup = $this->setUpMfa($this->lawyer);
        $this->assertSame(Mfa::ON, Mfa::state($this->lawyer->fresh()));
        $this->assertArrayNotHasKey('mfa_secret', $this->lawyer->fresh()->toArray());
        $this->assertStringNotContainsString($this->lawyer->fresh()->mfa_secret, \DB::table('users')->where('id', $this->lawyer->id)->value('mfa_secret'));

        // The code used for setup cannot be used again; the next one can, once.
        $this->signIn($this->lawyer);
        $this->get(route('crime.criminalCase.index'))->assertRedirect(route('mfa.challenge'));
        $this->get(route('mfa.challenge'))->assertOk()->assertDontSee('Criminal');
        $this->get(route('mfa.setup'))->assertRedirect('/home');
        $this->post(route('mfa.verify'), ['code' => $this->code($this->lawyer)])->assertSessionHasErrors('code');
        $this->travel(30)->seconds();
        $used = $this->code($this->lawyer);
        $this->post(route('mfa.verify'), ['code' => substr($used, 0, 3) . ' ' . substr($used, 3)])->assertRedirect(route('crime.criminalCase.index'));
        auth()->forgetGuards();
        $this->get('/home')->assertOk();
        $this->signIn($this->lawyer);
        $this->post(route('mfa.verify'), ['code' => $used])->assertSessionHasErrors('code');

        // A backup code works once too.
        $this->post(route('mfa.verify'), ['code' => strtoupper($backup[2])])->assertRedirect()->assertSessionHas('success');
        auth()->forgetGuards();
        $this->get('/home')->assertOk()->assertSee('You have 7 left');
        $this->signIn($this->lawyer);
        $this->post(route('mfa.verify'), ['code' => $backup[2]])->assertSessionHasErrors('code');
    }

    public function test_wrong_codes_lock_the_user_out_for_a_while(): void
    {
        $this->freezeTime();
        $this->setUpMfa($this->lawyer);
        $this->travel(60)->seconds();
        foreach (range(1, 5) as $try) {
            $this->signIn($this->lawyer); // a fresh session does not reset the count
            $this->post(route('mfa.verify'), ['code' => 'wrong'])->assertSessionHasErrors('code');
        }
        $this->post(route('mfa.verify'), ['code' => $this->code($this->lawyer)])->assertSessionHasErrors('code');
        $this->get('/home')->assertRedirect(route('mfa.challenge'));
        $this->travel(16)->minutes();
        $this->post(route('mfa.verify'), ['code' => $this->code($this->lawyer)])->assertSessionHasNoErrors();
        auth()->forgetGuards();
        $this->get('/home')->assertOk();
    }

    public function test_the_admin_turns_it_on_resets_it_and_turns_it_off(): void
    {
        $this->actingAs($this->admin);
        $list = fn () => Livewire::test(ListUsers::class);
        $state = fn () => Mfa::state($this->lawyer->fresh());

        $list()->assertTableActionHidden('mfaOff', $this->lawyer)->assertTableActionHidden('mfaReset', $this->lawyer)->callTableAction('mfaOn', $this->lawyer);
        $this->assertSame(Mfa::WAITING, $state());
        $this->setUpMfa($this->lawyer);

        // A reset ends the sign-in made with the old phone.
        Mfa::requireSetup($this->lawyer);
        auth()->forgetGuards();
        $this->get('/home')->assertRedirect(route('mfa.setup'));
        $this->setUpMfa($this->lawyer);

        $this->actingAs($this->admin);
        $list()->assertTableActionHidden('mfaOn', $this->lawyer->fresh())->callTableAction('mfaReset', $this->lawyer->fresh());
        $this->assertSame(Mfa::WAITING, $state());
        $list()->callTableAction('mfaOff', $this->lawyer->fresh());
        $this->assertSame(Mfa::OFF, $state());
        $this->signIn($this->lawyer);
        $this->get('/home')->assertOk();
    }

    public function test_the_admin_turns_it_on_and_off_for_everyone(): void
    {
        $this->setUpMfa($this->lawyer);
        $confirmed = $this->lawyer->fresh()->mfa_secret;
        $this->actingAs($this->admin);
        $states = fn () => User::orderBy('id')->get()->map(Mfa::state(...))->all();
        $list = fn () => Livewire::test(ListUsers::class);

        // Those already using it keep their setup; the administrator is sent to set it up.
        $list()->callAction('mfaAllOn')->assertRedirect();
        $this->assertSame([Mfa::WAITING, Mfa::ON], $states());
        $this->assertSame($confirmed, $this->lawyer->fresh()->mfa_secret);
        $list()->assertActionHidden('mfaAllOn')->callAction('mfaAllOff')->assertNoRedirect();
        $this->assertSame([Mfa::OFF, Mfa::OFF], $states());
        $list()->assertActionHidden('mfaAllOff')->assertActionVisible('mfaAllOn');

        // For themselves only, the same.
        $list()->callTableAction('mfaOn', $this->admin->fresh())->assertRedirect();
        $this->assertSame([Mfa::WAITING, Mfa::OFF], $states());
    }

    /** Knowing someone's email and password must not be enough to connect your own phone to their account. */
    public function test_a_stranger_with_the_password_cannot_connect_their_own_phone(): void
    {
        $old = Mfa::requireSetup($this->lawyer);
        $setup = Mfa::requireSetup($this->lawyer);
        $this->assertStringNotContainsString($setup, (string) \DB::table('users')->where('id', $this->lawyer->id)->value('mfa_recovery_codes'));
        $try = function (?string $setupCode) {
            $this->get(route('mfa.setup'))->assertOk()->assertSee('Setup code from the administrator');
            $secret = Crypt::decryptString(session('mfa_pending'));

            return $this->post(route('mfa.confirm'), ['code' => Totp::codeAt($secret, Totp::currentStep()), 'setup_code' => $setupCode]);
        };
        $this->signIn($this->lawyer);
        foreach ([null, '', 'abcde-fghjk', $old] as $wrong) {
            $try($wrong)->assertSessionHasErrors('setup_code');
        }
        $this->assertSame(Mfa::WAITING, Mfa::state($this->lawyer->fresh()));
        $this->get('/home')->assertRedirect(route('mfa.setup'));
        $this->post(route('own-password.save'), ['password' => 'stolen account', 'password_confirmation' => 'stolen account'])->assertRedirect(route('mfa.setup'));
        $try($setup)->assertRedirect(route('mfa.codes'));
        // Used up: it is not a backup code.
        $this->assertFalse(Mfa::accepts($this->lawyer, $setup));
    }

    public function test_the_setup_code_can_be_switched_off(): void
    {
        config(['auth.mfa_setup_code' => false]);
        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)->callTableBulkAction('slips', [$this->lawyer])->assertRedirect('/admin/users');
        $this->assertSame(Mfa::WAITING, Mfa::state($this->lawyer->fresh()));
        $this->assertNull(collect(session('filament.notifications'))->firstWhere('title', 'Write down the setup code'));

        $this->signIn($this->lawyer);
        $this->get(route('mfa.setup'))->assertOk()->assertDontSee('etup code');
        $secret = Crypt::decryptString(session('mfa_pending'));
        $this->post(route('mfa.confirm'), ['code' => Totp::codeAt($secret, Totp::currentStep())])->assertRedirect(route('mfa.codes'));
        $this->assertSame(Mfa::ON, Mfa::state($this->lawyer->fresh()));
    }

    public function test_the_admin_prints_slips_and_needs_no_code_for_themselves(): void
    {
        $blocked = User::factory()->create(['name' => 'Gone Away']);
        $blocked->setBlocked(true);
        $this->signIn($this->admin);
        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)->callAction('mfaAllOn')->assertRedirect(route('setup-slips'));

        // Their own phone first, then the slips for everyone else.
        $this->actingAs($this->admin->fresh());
        $this->get(route('setup-slips'))->assertRedirect(route('mfa.setup'));
        $this->get(route('mfa.setup'))->assertOk()->assertDontSee('Setup code from the administrator');
        $secret = Crypt::decryptString(session('mfa_pending'));
        $this->post(route('mfa.confirm'), ['code' => Totp::codeAt($secret, Totp::currentStep())])->assertRedirect(route('mfa.codes'));
        $this->post(route('mfa.codes.saved'))->assertRedirect(route('setup-slips'));
        $this->actingAs($this->admin->fresh());
        $slips = $this->get(route('setup-slips'))->assertOk()->assertSee($this->lawyer->name)->assertDontSee($this->admin->email)->assertDontSee('Gone Away');
        preg_match('/class="code">(\w{5}-\w{5})</', $slips->getContent(), $code);
        $this->assertTrue(Mfa::isSetupCode($this->lawyer->fresh(), $code[1]));

        // A new code for one person makes their slip useless, so it goes.
        Livewire::test(ListUsers::class)->callTableAction('mfaNewCode', $this->lawyer->fresh());
        $this->get(route('setup-slips'))->assertOk()->assertDontSee($code[1])->assertSee('Nothing to print');

        // For a ticked group: not those already using it.
        Livewire::test(ListUsers::class)->callTableBulkAction('slips', [$this->admin->fresh(), $this->lawyer->fresh()])->assertRedirect(route('setup-slips'));
        $this->assertSame(Mfa::ON, Mfa::state($this->admin->fresh()));
        $this->get(route('setup-slips'))->assertSee($this->lawyer->email);
        $this->post(route('setup-slips.done'))->assertRedirect('/admin/users');
        $this->get(route('setup-slips'))->assertDontSee($this->lawyer->email);

        Mfa::turnOff($this->lawyer);
        $this->flushSession();
        $this->actingAs($this->lawyer->fresh())->get(route('setup-slips'))->assertForbidden();
    }

    public function test_the_admin_dashboard_shows_what_needs_attention(): void
    {
        $new = User::factory()->create(['name' => 'No Role Yet']);
        Mfa::requireSetup($this->lawyer);
        $this->actingAs($this->admin);

        $this->get('/admin')->assertOk()->assertSee('OAG Administration')->assertDontSee('filamentphp.com', false)
            ->assertSee('Everyone with an account')->assertSee('There is only one administrator')->assertSee('Administrator without MFA')
            ->assertSee('Ask these people to set up MFA')->assertSee($this->lawyer->name)->assertSee('No Role Yet');
        Livewire::test(\App\Filament\Widgets\UserOverview::class)->assertSee('Waiting for setup')->assertSee('MFA off');
        Livewire::test(ListUsers::class)->set('activeTab', 'waiting')->assertCanSeeTableRecords([$this->lawyer])->assertCanNotSeeTableRecords([$this->admin, $new])
            ->set('activeTab', 'off')->assertCanSeeTableRecords([$this->admin, $new])->assertCanNotSeeTableRecords([$this->lawyer]);
        $this->lawyer->assignRole(\Spatie\Permission\Models\Role::findOrCreate('cm.user'));
        $this->get('/admin/users?activeTab=waiting')->assertOk()->assertSee($this->lawyer->email)->assertSee('Lawyer')->assertDontSee('cm.user')->assertDontSee($new->email);
        $this->get("/admin/users/{$this->lawyer->id}/edit")->assertOk()->assertSee('Reviews the cases given to them')->assertDontSee('cm.user');

        // Saving the edit page keeps the roles.
        Livewire::test(\App\Filament\Resources\UserResource\Pages\EditUser::class, ['record' => $this->lawyer->id])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($this->lawyer->fresh()->hasAllRoles(['user', 'cm.user']));
    }

    public function test_the_admin_adds_a_user(): void
    {
        $this->actingAs($this->admin);
        $role = (string) \Spatie\Permission\Models\Role::findByName('registrar')->id;
        $page = fn () => Livewire::test(\App\Filament\Resources\UserResource\Pages\CreateUser::class);

        $page()->fillForm(['name' => 'New Person', 'email' => $this->lawyer->email, 'password' => 'short', 'roles' => []])->call('create')
            ->assertHasFormErrors(['email' => 'unique', 'password' => 'min', 'roles' => 'required']);

        $new = $page()->fillForm(['name' => 'New Person', 'email' => 'new@example.com', 'roles' => [$role]])->callFormComponentAction('password', 'makePassword');
        $password = $new->get('data.password');
        $this->assertMatchesRegularExpression('/^\w{5}-\w{5}-\w{5}$/', $password);
        $new->call('create')->assertHasNoFormErrors()->assertRedirect('/admin/users');
        $user = User::firstWhere('email', 'new@example.com');
        $this->assertTrue(\Hash::check($password, $user->password) && $user->hasExactRoles('registrar'));
        $this->assertSame(Mfa::WAITING, Mfa::state($user));

        $page()->fillForm(['name' => 'Other', 'email' => 'other@example.com', 'password' => 'long enough now', 'roles' => [$role], 'mfa_on' => false])->call('create')->assertHasNoFormErrors();
        $this->assertSame(Mfa::OFF, Mfa::state(User::firstWhere('email', 'other@example.com')));
    }

    public function test_the_admin_edits_and_deletes_a_user(): void
    {
        $this->signIn($this->admin);
        $this->actingAs($this->admin);
        $page = fn (User $user) => Livewire::test(\App\Filament\Resources\UserResource\Pages\EditUser::class, ['record' => $user->id]);
        $this->get("/admin/users/{$this->lawyer->id}/edit")->assertOk()->assertSee('MFA: Off')->assertSee('Delete user');

        $page($this->lawyer)->assertActionHidden('mfaOff')->callAction('mfaOn')->assertSee('MFA: Waiting for setup')->callAction('mfaOff');
        $this->assertSame(Mfa::OFF, Mfa::state($this->lawyer->fresh()));
        $page($this->lawyer)->fillForm(['name' => 'Changed Name'])->call('save')->assertHasNoFormErrors()->assertRedirect('/admin/users');
        $this->assertTrue($this->lawyer->fresh()->name === 'Changed Name' && \Hash::check('a-test-password', $this->lawyer->fresh()->password));

        // Administrators cannot lock themselves out, and stay signed in after changing their own password.
        $page($this->admin)->assertActionHidden('delete')->fillForm(['roles' => []])->call('save')->assertHasFormErrors(['roles']);
        $this->assertTrue($this->admin->fresh()->hasRole('super_admin'));
        $this->get('/admin/users')->assertOk();
        $page($this->admin)->fillForm(['password' => 'a new password'])->call('save')->assertHasNoFormErrors();
        $this->actingAs($this->admin->fresh())->get('/admin/users')->assertOk();

        // Someone with work in the system stays, with their role; an unused account goes.
        $island = \DB::table('islands')->insertGetId(['island_name' => 'Tarawa', 'created_by' => $this->lawyer->id]);
        $page($this->lawyer)->callAction('delete')->assertNotified('Not deleted: this person has work in the system. Use Block sign-in instead.');
        $this->assertTrue($this->lawyer->fresh()->hasRole('user'));
        \DB::table('islands')->delete($island);
        $page($this->lawyer)->callAction('delete')->assertRedirect();
        $this->assertNull($this->lawyer->fresh());
    }

    public function test_it_protects_the_admin_panel_and_the_server_command_lets_the_admin_back_in(): void
    {
        $this->signIn($this->admin);
        $this->get('/admin/users')->assertOk()->assertSee('Turn on MFA');
        Mfa::requireSetup($this->admin);
        auth()->forgetGuards();
        $this->get('/admin/users')->assertRedirect(route('mfa.setup'));
        $this->withHeader('X-Livewire', '1')->post('/livewire/update')->assertForbidden();
        $this->flushHeaders();

        $this->artisan('mfa:off', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('mfa:off', ['email' => $this->admin->email])->assertSuccessful();
        auth()->forgetGuards();
        $this->get('/admin/users')->assertOk();
    }
}

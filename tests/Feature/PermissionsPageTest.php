<?php

namespace Tests\Feature;

use App\Filament\Resources\PermissionResource\Pages\ListPermissions;
use App\Filament\Resources\RoleResource\Pages\ListRoles;
use App\Models\User;
use App\Support\CaseSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The administrator decides which roles do which steps of a criminal case. */
class PermissionsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $dpp;

    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->admin = User::factory()->create(['name' => 'The Admin'])->assignRole('super_admin');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->actingAs($this->admin);
    }

    private function change(string $step, array $roles)
    {
        return Livewire::test(ListPermissions::class)->callTableAction('change', Permission::findByName($step),
            ['roles' => array_map(fn ($name) => (string) Role::findByName($name)->id, $roles), 'approval' => 'DPP letter']);
    }

    private function can(User $user, string $step): bool
    {
        return $user->fresh()->can($step);
    }

    public function test_a_step_moves_to_another_role_and_back(): void
    {
        $this->assertTrue(CaseSteps::isNormal());
        Livewire::test(ListPermissions::class)->assertActionHidden('normal')->assertTableActionHidden('change', Permission::findByName('DecideAgReview:Case'))
            ->assertTableActionHidden('change', Permission::findByName('RecordCourtCase:Case'));

        $this->change('Close:Case', ['dpp', 'registrar'])->assertHasNoTableActionErrors();
        $this->assertTrue($this->can($this->registrar, 'Close:Case') && $this->can($this->dpp, 'Close:Case'));
        $this->assertTrue($this->can($this->registrar, 'Create:Case'));
        $this->change('RecordClosure:Case', ['dpp'])->assertHasNoTableActionErrors();
        $this->assertTrue($this->can($this->dpp, 'RecordCourtCaseClosure:Case'));
        $this->assertFalse($this->can($this->registrar, 'ReturnMagistratesReferral:Case'));

        // The DPP is told, and the history says who, what and why.
        $this->assertSame(2, $this->dpp->notifications()->count());
        $this->assertSame(0, $this->registrar->notifications()->count());
        $first = CaseSteps::history()->firstWhere('what', 'Close a finished case: was DPP, now DPP, Registrar');
        $this->assertSame(['The Admin', 'DPP letter'], [$first->by, $first->approval]);
        $this->assertCount(2, CaseSteps::history());
        Livewire::test(ListPermissions::class)->mountAction('history')->assertSee('Close a finished case: was DPP');

        // Seeding again keeps the administrator's changes; "Back to normal" does not.
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->assertTrue($this->can($this->registrar, 'Close:Case'));
        Livewire::test(ListPermissions::class)->callAction('normal', ['approval' => 'DPP'])->assertHasNoActionErrors();
        $this->assertTrue(CaseSteps::isNormal());
        $this->assertFalse($this->can($this->registrar, 'Close:Case'));
        $this->assertTrue($this->can($this->registrar, 'RecordClosure:Case'));
    }

    public function test_it_refuses_changes_that_would_break_the_work(): void
    {
        $this->change('Close:Case', [])->assertHasTableActionErrors(['roles']);
        $this->change('Close:Case', ['ag'])->assertNotified('Not saved'); // nobody is AG here
        $this->change('Close:Case', ['user'])->assertNotified('Not saved'); // would show lawyers every case
        $this->dpp->setBlocked(true);
        $this->change('Create:Case', ['dpp'])->assertNotified('Not saved');
        $this->assertTrue(CaseSteps::isNormal());
        $this->assertCount(0, CaseSteps::history());

        Livewire::test(ListRoles::class)->callAction('newRole', ['name' => 'Lawyer', 'steps' => ['Close:Case'], 'approval' => 'x'])->assertHasActionErrors(['name']);
        Livewire::test(ListRoles::class)->callAction('newRole', ['name' => 'Senior Counsel', 'steps' => ['Close:Case'], 'approval' => 'x'])->assertHasActionErrors(['name']);
        Livewire::test(ListRoles::class)->callAction('newRole', ['name' => 'Boss', 'steps' => ['DecideAgReview:Case'], 'approval' => 'x'])->assertNotified('Not saved');
        $this->assertFalse(Role::where('name', 'Boss')->exists());
    }

    public function test_a_new_role_works_in_the_case_system(): void
    {
        Livewire::test(ListRoles::class)->callAction('newRole', ['name' => 'Chief Reviewer', 'steps' => ['Review:Case', 'Create:Case'], 'approval' => 'AG'])->assertHasNoActionErrors();
        $role = Role::findByName('Chief Reviewer');
        $this->get('/admin/users/create')->assertOk()->assertSee('Chief Reviewer')->assertSee('Register a new case. Check the lawyer', false);
        $person = User::factory()->create()->assignRole('Chief Reviewer');
        Livewire::test(ListRoles::class)->assertTableActionHidden('deleteRole', $role)->assertTableActionHidden('deleteRole', Role::findByName('staff'));
        $this->assertEqualsCanonicalizing([$this->dpp->id, $person->id], CaseSteps::people('Review:Case')->pluck('id')->all());

        $this->actingAs($person);
        $this->get('/home')->assertOk()->assertSee('Find a case');
        foreach (['crime.criminalCase.index', 'crime.ag-reviews.index', 'crime.CaseReview.index', 'crime.court-cases.index', 'crime.criminalCase.create'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get('/admin')->assertForbidden();

        $this->actingAs($this->admin);
        $person->syncRoles([]);
        Livewire::test(ListRoles::class)->callTableAction('deleteRole', $role->fresh());
        $this->assertFalse(Role::where('name', 'Chief Reviewer')->exists());
    }
}

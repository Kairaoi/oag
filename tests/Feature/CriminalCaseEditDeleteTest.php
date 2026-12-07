<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Editing a case: the Registrar until a lawyer accepts it, and the HOD at
 * any stage. Lawyers cannot.
 * Deleting a case: HOD only. Everyone else may only view.
 */
class CriminalCaseEditDeleteTest extends TestCase
{
    use RefreshDatabase;

    private array $users = [];
    private CriminalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->users = [
            'hod' => User::factory()->create()->assignRole('dpp'),
            'registrar' => User::factory()->create()->assignRole('registrar'),
            'lawyer' => User::factory()->create()->assignRole('user'),
            'otherLawyer' => User::factory()->create()->assignRole('user'),
            'allocator' => User::factory()->create()->givePermissionTo(['Allocate:Case', 'Reallocate:Case']),
            'ag' => User::factory()->create()->assignRole('ag'),
        ];

        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $this->case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Test',
            'date_file_received' => now()->subMonth(),
            'island_id' => $islandId,
            'lawyer_id' => $this->users['lawyer']->id,
            'status' => 'accepted',
            'created_by' => $this->users['registrar']->id,
        ]);
    }

    public function test_hod_can_edit_at_every_stage_and_lawyers_at_none(): void
    {
        $edit = route('crime.criminalCase.edit', $this->case->id);
        foreach (['pending', 'allocated', 'accepted', 'closed'] as $status) {
            // Unallocated cases are not the lawyer's to edit either.
            $this->case->update(['status' => $status, 'lawyer_id' => $status === 'pending' ? null : $this->users['lawyer']->id]);
            $this->actingAs($this->users['hod'])->get($edit)->assertOk();
            $this->actingAs($this->users['lawyer'])->get($edit)->assertForbidden();
            $show = $this->get(route('crime.criminalCase.show', $this->case->id));
            $status === 'pending' ? $show->assertForbidden() : $show->assertOk()->assertDontSee($edit, false);
        }
        $this->get(route('crime.criminalCase.index'))->assertOk()->assertSee('canEditAnyCase: false', false);
    }

    public function test_others_cannot_edit_or_update_the_case(): void
    {
        // The case is accepted, so the Registrar is locked out too.
        foreach (['lawyer', 'otherLawyer', 'allocator', 'ag', 'registrar'] as $who) {
            $this->actingAs($this->users[$who])->get(route('crime.criminalCase.edit', $this->case->id))
                ->assertForbidden();
            $this->actingAs($this->users[$who])->put(route('crime.criminalCase.update', $this->case->id), [
                'case_name' => 'Hijacked',
            ])->assertForbidden();
        }
        $this->assertSame('Republic vs Test', $this->case->fresh()->case_name);
    }

    public function test_registrar_can_edit_only_until_a_lawyer_accepts(): void
    {
        foreach (['pending', 'allocated', 'reallocated'] as $status) {
            $this->case->update(['status' => $status]);
            $this->actingAs($this->users['registrar'])->get(route('crime.criminalCase.edit', $this->case->id))
                ->assertOk();
        }

        foreach (['accepted', 'closed'] as $status) {
            $this->case->update(['status' => $status]);
            $this->actingAs($this->users['registrar'])->get(route('crime.criminalCase.edit', $this->case->id))
                ->assertForbidden();
        }
    }

    public function test_look_alike_police_file_numbers_are_refused(): void
    {
        $this->case->update(['case_file_number' => 'c/n 3']);
        $details = fn (string $number) => [
            'case_file_number' => $number, 'case_name' => 'Republic vs Other',
            'date_file_received' => now()->subDay()->toDateString(), 'island_id' => $this->case->island_id,
        ];

        foreach (['c/n3', 'C/N 3', 'c/n  3'] as $number) {
            $this->actingAs($this->users['registrar'])->post(route('crime.criminalCase.store'), $details($number))
                ->assertSessionHasErrors('case_file_number');
        }
        $this->post(route('crime.criminalCase.store'), $details('c/n 4'))->assertSessionDoesntHaveErrors('case_file_number');

        // A pair registered earlier: other details can still be edited, but
        // a number cannot be changed into another look-alike.
        $twin = CriminalCase::create($details('c/n3') + ['status' => 'pending', 'created_by' => $this->users['registrar']->id]);
        $update = route('crime.criminalCase.update', $twin->id);
        $this->actingAs($this->users['hod'])->put($update, $details('c/n3'))->assertSessionDoesntHaveErrors('case_file_number');
        $this->put($update, $details('c/n  3'))->assertSessionHasErrors('case_file_number');
        $this->put($update, $details('c/n 5'))->assertSessionHasNoErrors();
        $this->assertSame('c/n 5', $twin->fresh()->case_file_number);
    }

    public function test_only_the_hod_can_delete_a_case(): void
    {
        foreach (['registrar', 'lawyer', 'allocator', 'ag'] as $who) {
            $this->actingAs($this->users[$who])->delete(route('crime.criminalCase.destroy', $this->case->id))
                ->assertForbidden();
        }
        $this->assertNotNull(CriminalCase::find($this->case->id));

        $this->actingAs($this->users['hod'])->delete(route('crime.criminalCase.destroy', $this->case->id))
            ->assertRedirect(route('crime.criminalCase.index'));
        $this->assertNull(CriminalCase::find($this->case->id));
    }

    public function test_show_page_only_offers_the_buttons_the_user_may_use(): void
    {
        $edit = route('crime.criminalCase.edit', $this->case->id);

        $this->actingAs($this->users['allocator'])->get(route('crime.criminalCase.show', $this->case->id))
            ->assertOk()
            ->assertDontSee($edit, false)
            ->assertDontSee('Are you sure you want to delete this case?');

        $this->actingAs($this->users['hod'])->get(route('crime.criminalCase.show', $this->case->id))
            ->assertOk()
            ->assertSee($edit, false)
            ->assertSee('Are you sure you want to delete this case?');
    }

    /** Accused and victims follow the same rule as the case details. */
    public function test_accused_and_victims_follow_the_case_edit_rule(): void
    {
        $person = ['first_name' => 'Tio', 'last_name' => 'Test', 'gender' => 'Male', 'date_of_birth' => '1990-01-01',
            'island_id' => $this->case->island_id, 'case_id' => $this->case->id];
        $models = ['accused' => \App\Models\OAG\Crime\Accused::class, 'victim' => \App\Models\OAG\Crime\Victim::class];
        $addPage = ['accused' => 'crime.criminalCase.createAccused', 'victim' => 'crime.criminalCase.createVictim'];

        foreach ($models as $kind => $model) {
            $this->case->update(['status' => 'accepted']);
            $record = $model::create($person + ['age' => '30', 'created_by' => $this->users['registrar']->id]);
            $canEdit = fn () => $this->getJson(route("crime.$kind.datatables"))->assertOk()->json('data.0.can_edit');

            foreach (['lawyer', 'otherLawyer', 'allocator', 'ag', 'registrar'] as $who) {
                $this->actingAs($this->users[$who]);
                $this->get(route($addPage[$kind], $this->case->id))->assertForbidden();
                $this->post(route("crime.$kind.store"), $person)->assertForbidden();
                $this->get(route("crime.$kind.edit", $record->id))->assertForbidden();
                $this->put(route("crime.$kind.update", $record->id), ['first_name' => 'Hijacked'] + $person)->assertForbidden();
                $this->delete(route("crime.$kind.destroy", $record->id))->assertForbidden();
                if ($who === 'otherLawyer') {
                    $this->get(route("crime.$kind.show", $record->id))->assertForbidden();
                    $this->getJson(route("crime.$kind.datatables"))->assertOk()->assertJsonCount(0, 'data');
                    continue;
                }
                $this->get(route("crime.$kind.show", $record->id))->assertOk();
                $this->assertFalse($canEdit());
            }
            $this->get(route("crime.$kind.create"))->assertOk(); // the Registrar, for another case
            $this->actingAs($this->users['lawyer'])->get(route("crime.$kind.create"))->assertForbidden();
            $this->get(route("crime.$kind.index"))->assertOk()->assertDontSee(route("crime.$kind.create"), false);
            $this->assertSame('Tio', $record->fresh()->first_name);
            $this->assertSame(1, $model::count());

            // The DPP at any stage, the Registrar until a lawyer accepts.
            foreach (['hod' => 'accepted', 'registrar' => 'allocated'] as $who => $status) {
                $this->case->update(['status' => $status]);
                $this->actingAs($this->users[$who]);
                $this->assertTrue($canEdit());
                $this->get(route($addPage[$kind], $this->case->id))->assertOk();
                $this->post(route("crime.$kind.store"), $person)->assertSessionHasNoErrors()->assertRedirect();
                $this->get(route("crime.$kind.edit", $record->id))->assertOk();
                $this->put(route("crime.$kind.update", $record->id), ['first_name' => "By $who"] + $person)
                    ->assertSessionHasNoErrors()->assertRedirect();
                $this->assertSame("By $who", $record->fresh()->first_name);
            }
            $this->assertSame(3, $model::count());

            // The Registrar cannot move someone onto an accepted case.
            $accepted = $this->case->replicate()->fill(['case_file_number' => 'TEST-' . uniqid(), 'status' => 'accepted']);
            $accepted->save();
            $this->put(route("crime.$kind.update", $record->id), ['case_id' => $accepted->id] + $person)->assertForbidden();
            $this->assertSame($this->case->id, (int) $record->fresh()->case_id);

            $this->delete(route("crime.$kind.destroy", $record->id));
            $this->assertNull($model::find($record->id));

            // A rejected case is locked for everyone until it is reallocated.
            $this->case->update(['status' => 'rejected']);
            $this->actingAs($this->users['hod'])->post(route("crime.$kind.store"), $person)->assertForbidden();
        }
    }
}

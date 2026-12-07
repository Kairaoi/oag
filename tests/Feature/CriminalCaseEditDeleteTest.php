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
            $this->get(route('crime.criminalCase.show', $this->case->id))->assertOk()->assertDontSee($edit, false);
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
}

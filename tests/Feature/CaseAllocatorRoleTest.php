<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * A Deputy DPP given only Allocate:Case and Reallocate:Case: may allocate and reallocate cases to lawyers on
 * the DPP's behalf, nothing more.
 */
class CaseAllocatorRoleTest extends TestCase
{
    use RefreshDatabase;

    private User $allocator;
    private User $lawyer;
    private User $otherLawyer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->allocator = User::factory()->create()->givePermissionTo(['Allocate:Case', 'Reallocate:Case']);
        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->otherLawyer = User::factory()->create()->assignRole('user');
    }

    private function makeCase(array $attrs = []): CriminalCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);

        return CriminalCase::create($attrs + [
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Test',
            'date_file_received' => now()->subMonth(),
            'island_id' => $islandId,
            'status' => 'pending',
            'created_by' => $this->allocator->id,
        ]);
    }

    public function test_allocator_can_allocate_a_new_case_to_a_lawyer(): void
    {
        $case = $this->makeCase();

        // Only lawyers are offered, each with their workload.
        $busy = $this->makeCase(['status' => 'accepted', 'lawyer_id' => $this->lawyer->id]);
        $nonLawyer = \App\Models\User::factory()->create(['name' => 'Not A Lawyer'])->assignRole('ag');
        $this->actingAs($this->allocator)->get(route('crime.criminalCase.allocateForm', $case->id))->assertOk()
            ->assertSee('Allocate a lawyer')
            ->assertSee($this->lawyer->name)->assertSee('1 in hand')
            ->assertDontSee('Not A Lawyer')
            ->assertSee('Lightest workload first');
        $this->actingAs($this->allocator)->post(route('crime.criminalCase.allocateLawyer', $case->id), [
            'to_lawyer_id' => $this->lawyer->id, 'reallocation_date' => now('Pacific/Tarawa')->addDay()->toDateString(),
        ])->assertSessionHasErrors('reallocation_date');
        $this->actingAs($this->allocator)->post(route('crime.criminalCase.allocateLawyer', $case->id), [
            'to_lawyer_id' => $this->lawyer->id,
            'reallocation_date' => now()->toDateString(),
        ])->assertRedirect();
        $busy->delete();

        $case->refresh();
        $this->assertSame('allocated', $case->status);
        $this->assertSame($this->lawyer->id, (int) $case->lawyer_id);
        $this->assertSame($this->allocator->id, (int) $case->allocated_by);
    }

    public function test_allocator_can_reallocate_a_rejected_case(): void
    {
        $case = $this->makeCase(['status' => 'rejected', 'lawyer_id' => $this->lawyer->id]);

        $this->actingAs($this->allocator)->get(route('crime.criminalCase.showReallocationForm', $case->id))->assertOk();
        $this->actingAs($this->allocator)->post(route('crime.criminalCase.reallocate', $case->id), [
            'to_lawyer_id' => $this->otherLawyer->id,
            'reallocation_reason' => 'Conflict of interest',
            'reallocation_date' => now()->toDateString(),
        ])->assertRedirect();

        $case->refresh();
        $this->assertSame('reallocated', $case->status);
        $this->assertSame($this->otherLawyer->id, (int) $case->lawyer_id);
    }

    public function test_allocator_sees_allocation_work_on_the_crime_board(): void
    {
        $this->makeCase();

        $this->actingAs($this->allocator)->get(route('crime.boards.index'))
            ->assertOk()
            ->assertSee('Cases to allocate to a lawyer')
            ->assertDontSee('Finished matters ready to close');
    }

    public function test_allocator_has_none_of_the_other_hod_powers(): void
    {
        $case = $this->makeCase(['status' => 'accepted', 'lawyer_id' => $this->lawyer->id]);

        $this->actingAs($this->allocator)->get(route('crime.criminalCase.close', $case->id))->assertForbidden();
        $this->actingAs($this->allocator)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertForbidden();
        $this->assertNotSame('closed', $case->fresh()->status);
    }

    public function test_the_lawyer_cannot_be_set_by_editing_or_registering_a_case(): void
    {
        $registrar = User::factory()->create()->assignRole('registrar');
        $case = $this->makeCase();

        // The edit form shows the lawyer read-only, and an update can't set it.
        $this->actingAs($registrar)->get(route('crime.criminalCase.edit', $case->id))
            ->assertOk()->assertSee('Not yet allocated')->assertDontSee('name="lawyer_id"', false);
        $this->actingAs($registrar)->put(route('crime.criminalCase.update', $case->id), [
            'case_file_number' => $case->case_file_number, 'case_name' => 'Renamed',
            'date_file_received' => now()->toDateString(), 'island_id' => $case->island_id,
            'lawyer_id' => $this->lawyer->id,
        ])->assertSessionHasErrors('lawyer_id');
        $this->assertNull($case->fresh()->lawyer_id);
        $this->assertSame('pending', $case->fresh()->status);

        // Registering a case pre-assigned to a lawyer is refused too.
        $this->actingAs($registrar)->post(route('crime.criminalCase.store'), [
            'case_file_number' => 'NEW-' . uniqid(), 'case_name' => 'Republic vs Shortcut',
            'date_file_received' => now()->toDateString(), 'island_id' => $case->island_id,
            'lawyer_id' => $this->lawyer->id,
        ])->assertSessionHasErrors('lawyer_id');
        $this->assertDatabaseMissing('cases', ['case_name' => 'Republic vs Shortcut']);
    }

    public function test_lawyers_cannot_allocate_or_reallocate(): void
    {
        $case = $this->makeCase();

        $this->actingAs($this->lawyer)->get(route('crime.criminalCase.allocateForm', $case->id))->assertForbidden();
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.allocateLawyer', $case->id), [
            'to_lawyer_id' => $this->lawyer->id,
            'reallocation_date' => now()->toDateString(),
        ])->assertForbidden();
        $this->actingAs($this->lawyer)->get(route('crime.criminalCase.showReallocationForm', $case->id))->assertForbidden();
        $this->assertNull($case->fresh()->lawyer_id);
    }
}

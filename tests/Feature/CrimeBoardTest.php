<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Support\CrimeWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrimeBoardTest extends TestCase
{
    use DatabaseTransactions;

    private User $lawyer;
    private User $otherLawyer;
    private User $hod;
    private User $ag;
    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cm.user', 'cm.admin', 'cm.ag', 'cm.registrar'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('cm.user');
        $this->otherLawyer = User::factory()->create()->assignRole('cm.user');
        $this->hod = User::factory()->create()->assignRole('cm.admin');
        $this->ag = User::factory()->create()->assignRole('cm.ag');
        $this->registrar = User::factory()->create()->assignRole('cm.registrar');
    }

    private function makeCase(string $name, string $status, ?User $lawyer): CriminalCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);

        return CriminalCase::create([
            'case_file_number' => 'BRD-' . uniqid(),
            'case_name' => $name,
            'date_file_received' => now()->subMonth(),
            'island_id' => $islandId,
            'lawyer_id' => $lawyer?->id,
            'status' => $status,
            'created_by' => $this->registrar->id,
        ]);
    }

    public function test_board_shows_real_cases_by_workflow_stage_and_no_sample_data(): void
    {
        $this->makeCase('Republic vs Unallocated', 'pending', null);
        $this->makeCase('Republic vs Allocated', 'allocated', $this->lawyer);
        $judged = $this->makeCase('Republic vs Judged', 'accepted', $this->lawyer);
        CourtCase::create([
            'case_id' => $judged->id, 'charge_file_dated' => now()->subMonths(3),
            'judgment_delivered_date' => now()->subDay(), 'verdict' => 'guilty', 'created_by' => $this->lawyer->id,
        ]);

        $this->actingAs($this->hod)->get(route('crime.boards.index'))
            ->assertOk()
            ->assertSee('Republic vs Unallocated')
            ->assertSee('Republic vs Judged')
            ->assertSee('Awaiting Allocation')
            ->assertSee('Cases to allocate to a lawyer')
            ->assertSee('Finished matters ready to close')
            ->assertDontSee('C-2025-001')
            ->assertDontSee('Theft at Main Street')
            ->assertDontSee('2 hours ago');

        // Filtering to one stage lists only that stage's cases.
        $this->actingAs($this->hod)->get(route('crime.boards.index', ['stage' => 'court']))
            ->assertOk()
            ->assertSee('Republic vs Judged')
            ->assertDontSee('Republic vs Unallocated');
    }

    public function test_lawyer_sees_their_own_work_and_not_other_lawyers_cases(): void
    {
        $this->makeCase('Republic vs Mine', 'allocated', $this->lawyer);
        $this->makeCase('Republic vs Theirs', 'allocated', $this->otherLawyer);

        $this->actingAs($this->lawyer)->get(route('crime.boards.index'))
            ->assertOk()
            ->assertSee('Republic vs Mine')
            ->assertDontSee('Republic vs Theirs')
            ->assertSee('Cases allocated to you to accept or reject');

        // ...and search can't reach other lawyers' cases either.
        $this->actingAs($this->lawyer)->get(route('crime.boards.index', ['q' => 'Republic vs']))
            ->assertOk()
            ->assertSee('Search results')
            ->assertDontSee('Republic vs Theirs');
    }

    public function test_role_specific_attention_items(): void
    {
        $case = $this->makeCase('Republic vs Approved', 'accepted', $this->lawyer);
        DB::table('ag_reviews')->insert([
            'case_id' => $case->id, 'submitted_by' => $this->lawyer->id, 'submitted_at' => now()->toDateString(),
            'ag_decision' => 'approved', 'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->registrar)->get(route('crime.boards.index'))
            ->assertOk()
            ->assertSee('AG-approved cases to dispatch to the High Court Registry')
            ->assertSee('Register case');

        $this->actingAs($this->ag)->get(route('crime.boards.index'))
            ->assertOk()
            ->assertDontSee('Register case');
    }

    public function test_search_finds_cases_accused_and_victims(): void
    {
        $case = $this->makeCase('Republic vs Tekaai', 'accepted', $this->lawyer);
        DB::table('accused')->insert([
            'case_id' => $case->id, 'first_name' => 'Baraniko', 'last_name' => 'Tekaai', 'age' => '30',
            'date_of_birth' => '1996-01-01', 'gender' => 'Male', 'island_id' => $case->island_id,
            'created_by' => $this->registrar->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->hod)->get(route('crime.boards.index', ['q' => 'tekaai']))
            ->assertOk()
            ->assertSee('Republic vs Tekaai')
            ->assertSee('Baraniko Tekaai');

        $this->actingAs($this->hod)->get(route('crime.boards.index', ['q' => 'zzznomatch']))
            ->assertOk()
            ->assertSee('No matching cases, accused or victims.');
    }

    public function test_every_derived_status_maps_to_a_stage(): void
    {
        $labels = ['Pending Allocation', 'Allocated', 'Under Review', 'Reviewed', 'Returned — Further Action Required',
            'Submitted to AG', 'Returned for Revision', 'AG Approved', 'Dispatched', 'Pending in Court', 'Judgment Delivered', 'Judgment — Won', 'Judgment — Lost',
            'With DPP', 'Returned by AG', 'Approved — Return to Police', 'Returned to Police', 'Appeal Lodged by Accused', 'Appeal Allocated',
            'Appealed', 'Court of Appeal', 'Appeal Withdrawn', 'Closed', 'Closed — Insufficient Evidence', 'Completed', 'Rejected'];

        $mapped = collect(CrimeWorkflow::STAGES)->flatMap(fn ($s) => $s['statuses'])->all();
        foreach ($labels as $label) {
            $this->assertContains($label, $mapped, "No workflow stage for '$label'");
        }
    }
}

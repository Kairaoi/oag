<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Case closure, appeal-needs-judgment, and registration role rules.
 */
class CriminalCaseLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    private User $lawyer;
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
        $this->hod = User::factory()->create()->assignRole('cm.admin');
        $this->ag = User::factory()->create()->assignRole('cm.ag');
        $this->registrar = User::factory()->create()->assignRole('cm.registrar');
    }

    private function makeCase(): CriminalCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);

        return CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Test',
            'date_file_received' => now()->subYear(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->hod->id,
        ]);
    }

    private function addCourtCase(CriminalCase $case, bool $judged): CourtCase
    {
        return CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->subMonths(6),
            'judgment_delivered_date' => $judged ? now()->subWeek() : null,
            'verdict' => 'guilty',
            'created_by' => $this->lawyer->id,
        ]);
    }

    private function approveByAg(CriminalCase $case): void
    {
        DB::table('ag_reviews')->insert([
            'case_id' => $case->id,
            'submitted_by' => $this->lawyer->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => 'approved',
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function datatableRow(CriminalCase $case, User $as)
    {
        $this->actingAs($as);

        return app(CriminalCaseRepository::class)->getForDataTable()->firstWhere('id', $case->id);
    }

    // --- Closing a finished matter -------------------------------------

    public function test_hod_can_close_a_finished_matter(): void
    {
        $case = $this->makeCase();
        $this->addCourtCase($case, judged: true);

        $this->assertTrue($this->datatableRow($case, $this->hod)->can_close);

        $this->actingAs($this->hod)->get(route('crime.criminalCase.close', $case->id))
            ->assertOk()->assertSee('Reason / final outcome');

        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(),
            'closure_notes' => 'Convicted and sentenced; no appeal lodged.',
        ])->assertRedirect(route('crime.criminalCase.index'));

        $case->refresh();
        $this->assertSame('closed', $case->status);
        $this->assertSame($this->hod->id, (int) $case->closed_by);
        $this->assertSame('Closed', $this->datatableRow($case, $this->hod)->case_status);
    }

    public function test_case_cannot_be_closed_while_something_is_still_running(): void
    {
        // No judgment yet.
        $case = $this->makeCase();
        $this->addCourtCase($case, judged: false);
        $this->assertFalse($this->datatableRow($case, $this->hod)->can_close);
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertSessionHasErrors('case');
        $this->assertSame('accepted', $case->fresh()->status);

        // Judgment in, but an appeal advised by the AG is still with the DPP.
        $case2 = $this->makeCase();
        $court = $this->addCourtCase($case2, judged: true);
        AppealAssessment::create([
            'case_id' => $case2->id, 'court_case_id' => $court->id, 'lawyer_id' => $this->lawyer->id,
            'has_grounds' => true, 'status' => AppealAssessment::STATUS_ADVISED, 'ag_decision' => 'advised',
        ]);
        $this->assertFalse($this->datatableRow($case2, $this->hod)->can_close);
        $this->actingAs($this->hod)->get(route('crime.criminalCase.close', $case2->id))
            ->assertOk()->assertSee('still with the DPP');
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case2->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertSessionHasErrors('case');

        // Judgment in, but an appeal is still pending.
        $case3 = $this->makeCase();
        $this->addCourtCase($case3, judged: true);
        DB::table('appeal_details')->insert([
            'case_id' => $case3->id, 'appeal_case_number' => 'APP-' . uniqid(), 'filing_date_source' => 'defendant', 'appeal_status' => 'pending',
            'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertFalse($this->datatableRow($case3, $this->hod)->can_close);
    }

    public function test_only_the_hod_can_close_a_case(): void
    {
        $case = $this->makeCase();
        $this->addCourtCase($case, judged: true);

        $this->actingAs($this->lawyer)->get(route('crime.criminalCase.close', $case->id))->assertForbidden();
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertForbidden();
        $this->assertSame('accepted', $case->fresh()->status);
    }

    public function test_lost_case_without_appeal_advice_is_closed_by_the_dpp(): void
    {
        // Procedure 16: if the AG advises no appeal, the matter is finished and
        // the DPP closes it; while an AG advice is with the DPP it stays open.
        $case = $this->makeCase();
        $court = $this->addCourtCase($case, judged: true);
        $court->update(['verdict' => 'not_guilty']);
        $this->assertTrue($this->datatableRow($case, $this->hod)->can_close);

        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $court->id), ['grounds' => ['Misdirection']]);
        $this->assertFalse($this->datatableRow($case, $this->hod)->can_close);
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertSessionHasErrors();
        $this->assertNotSame('closed', $case->fresh()->status);
    }

    // --- Appeals need a judgment -------------------------------------

    public function test_appeal_and_court_of_appeal_require_a_delivered_judgment(): void
    {
        $case = $this->makeCase();
        $this->approveByAg($case);
        $this->addCourtCase($case, judged: false);

        $this->assertFalse((bool) $this->datatableRow($case, $this->lawyer)->judged_court_case_count);

        // Defence appeal with no judgment -> blocked before validation.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), [
            'case_id' => $case->id, 'filing_date_type' => 'defendant',
        ])->assertForbidden();
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), [
            'case_id' => $case->id,
        ])->assertForbidden();

        // An earlier appeal's judgment is enough for the Court of Appeal.
        DB::table('appeal_details')->insert([
            'case_id' => $case->id, 'appeal_case_number' => 'APP-' . uniqid(), 'filing_date_source' => 'defendant', 'appeal_status' => 'dismissed',
            'judgment_delivered_date' => now()->subDay(), 'created_by' => $this->lawyer->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), ['case_id' => $case->id])
            ->assertStatus(302); // passes authorization, fails ordinary validation

        // ...but not for a first appeal, which is against the court case's judgment.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), [
            'case_id' => $case->id, 'filing_date_type' => 'defendant',
        ])->assertForbidden();
    }

    // --- Registration --------------------------------------------------

    public function test_only_the_law_clerk_can_register_a_case(): void
    {
        $outsider = User::factory()->create(); // logged in, no criminal role

        // Procedure step 1: files are received only by the law clerk (Registrar).
        foreach ([$outsider, $this->ag, $this->hod, $this->lawyer] as $user) {
            $this->actingAs($user)->get(route('crime.criminalCase.create'))->assertForbidden();
            $this->actingAs($user)->post(route('crime.criminalCase.store'), [])->assertForbidden();
            $this->actingAs($user)->get(route('home'))->assertOk()->assertDontSee('New Case');
        }

        $this->actingAs($this->registrar)->get(route('crime.criminalCase.create'))->assertOk();
        $this->actingAs($this->registrar)->get(route('home'))->assertOk()->assertSee('New Case');
    }

    public function test_unused_case_statuses_are_rejected_by_the_database(): void
    {
        $case = $this->makeCase();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('cases')->where('id', $case->id)->update(['status' => 'courtcased']);
    }
}

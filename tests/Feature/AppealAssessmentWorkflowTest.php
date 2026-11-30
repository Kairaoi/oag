<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppealAssessmentWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private User $lawyer;
    private User $otherLawyer;
    private User $hod;
    private User $ag;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cm.user', 'cm.admin', 'cm.ag'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('cm.user');
        $this->otherLawyer = User::factory()->create()->assignRole('cm.user');
        $this->hod = User::factory()->create()->assignRole('cm.admin');
        $this->ag = User::factory()->create()->assignRole('cm.ag');
    }

    private function makeCourtCase(bool $judgmentIssued = true): CourtCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);

        $case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'R v Test',
            'date_file_received' => now()->subYear(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->hod->id,
        ]);

        return CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->subMonths(6),
            'judgment_delivered_date' => $judgmentIssued ? now()->subWeek() : null,
            'verdict' => 'not_guilty',
            'created_by' => $this->lawyer->id,
        ]);
    }

    public function test_grounds_flow_through_hod_and_ag_then_outcome_is_recorded(): void
    {
        $courtCase = $this->makeCourtCase();

        $this->actingAs($this->lawyer)
            ->get(route('crime.court-cases.show', $courtCase->id))
            ->assertOk()->assertSee('Assess grounds for appeal');

        $this->actingAs($this->lawyer)
            ->get(route('crime.appeal-assessments.create', $courtCase->id))
            ->assertOk();

        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.store'), [
            'court_case_id' => $courtCase->id,
            'has_grounds' => '1',
            'transcript_status' => 'part_of_judgment',
            'grounds' => ['Judge misdirected on the law of self-defence', '', 'Verdict unsupported by the evidence'],
        ])->assertRedirect();

        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->assertSame(AppealAssessment::STATUS_PENDING_HOD, $assessment->status);
        $this->assertCount(2, $assessment->grounds, 'blank grounds are dropped');

        // Lawyer cannot skip the HOD; AG cannot act before HOD.
        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.hod-decision', $assessment->id), ['decision' => 'agreed'])->assertForbidden();
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.ag-decision', $assessment->id), ['decision' => 'confirmed'])->assertStatus(422);

        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.hod-decision', $assessment->id), ['decision' => 'agreed']);
        $this->assertSame(AppealAssessment::STATUS_PENDING_AG, $assessment->fresh()->status);

        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.ag-decision', $assessment->id), ['decision' => 'confirmed']);
        $assessment->refresh();
        $this->assertSame(AppealAssessment::STATUS_CONFIRMED, $assessment->status);
        $this->assertNotSame('closed', $courtCase->case->fresh()->status);

        $this->actingAs($this->lawyer)->get(route('crime.appeal-assessments.show', $assessment->id))
            ->assertOk()->assertSee('Record appeal outcome');

        $grounds = $assessment->grounds;
        $this->actingAs($this->lawyer)->put(route('crime.appeal-assessments.outcome.update', $assessment->id), [
            'appeal_outcome' => 'partly_allowed',
            'appeal_outcome_date' => now()->toDateString(),
            'findings' => [
                $grounds[0]->id => ['court_finding' => 'upheld', 'court_principles' => 'Self-defence direction must address honest belief.'],
                $grounds[1]->id => ['court_finding' => 'rejected', 'court_principles' => null],
            ],
        ])->assertRedirect();

        $assessment->refresh();
        $this->assertSame('partly_allowed', $assessment->appeal_outcome);
        $this->assertSame('upheld', $assessment->grounds[0]->court_finding);
        $this->assertSame('Self-defence direction must address honest belief.', $assessment->grounds[0]->court_principles);
    }

    public function test_ag_confirming_no_grounds_closes_the_case(): void
    {
        $courtCase = $this->makeCourtCase();

        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.store'), [
            'court_case_id' => $courtCase->id,
            'has_grounds' => '0',
            'assessment_notes' => 'Judgment is sound.',
        ]);
        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();

        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.hod-decision', $assessment->id), ['decision' => 'agreed']);
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.ag-decision', $assessment->id), ['decision' => 'confirmed']);

        $this->assertSame('closed', $courtCase->case->fresh()->status);
        $this->assertFalse($assessment->fresh()->canRecordOutcome());
    }

    public function test_return_requires_comments_and_lawyer_can_resubmit(): void
    {
        $courtCase = $this->makeCourtCase();

        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.store'), [
            'court_case_id' => $courtCase->id,
            'has_grounds' => '1',
            'grounds' => ['Sentence manifestly inadequate'],
        ]);
        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();

        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.hod-decision', $assessment->id), ['decision' => 'returned'])
            ->assertSessionHasErrors('comments');

        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.hod-decision', $assessment->id), [
            'decision' => 'returned', 'comments' => 'Cite the sentencing authorities.',
        ]);
        $this->assertSame(AppealAssessment::STATUS_RETURNED, $assessment->fresh()->status);

        $this->actingAs($this->lawyer)->put(route('crime.appeal-assessments.update', $assessment->id), [
            'has_grounds' => '1',
            'grounds' => ['Sentence manifestly inadequate per R v Tebano'],
        ])->assertRedirect();

        $assessment->refresh();
        $this->assertSame(AppealAssessment::STATUS_PENDING_HOD, $assessment->status);
        $this->assertNull($assessment->hod_decision);
        $this->assertSame('Sentence manifestly inadequate per R v Tebano', $assessment->grounds->first()->ground);
    }

    public function test_validation_and_access_rules(): void
    {
        $courtCase = $this->makeCourtCase();

        // "Yes" needs at least one ground.
        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.store'), [
            'court_case_id' => $courtCase->id,
            'has_grounds' => '1',
            'grounds' => [''],
        ])->assertSessionHasErrors('grounds');

        // A lawyer not assigned to the case cannot assess it.
        $this->actingAs($this->otherLawyer)
            ->get(route('crime.appeal-assessments.create', $courtCase->id))
            ->assertForbidden();

        // No judgment yet -> sent back to the court case.
        $pending = $this->makeCourtCase(judgmentIssued: false);
        $this->actingAs($this->lawyer)
            ->get(route('crime.appeal-assessments.create', $pending->id))
            ->assertRedirect(route('crime.court-cases.show', $pending->id));
    }
}

<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    /** Push an assessment all the way to AG confirmation. */
    private function confirmAssessment(CourtCase $courtCase, bool $hasGrounds, array $extra = []): AppealAssessment
    {
        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.store'), array_merge([
            'court_case_id' => $courtCase->id,
            'has_grounds' => $hasGrounds ? '1' : '0',
            'grounds' => $hasGrounds ? ['Misdirection on the law'] : [],
        ], $extra));
        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.hod-decision', $assessment->id), ['decision' => 'agreed']);
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.ag-decision', $assessment->id), ['decision' => 'confirmed']);

        return $assessment->fresh();
    }

    private function approveByAg(CourtCase $courtCase): void
    {
        DB::table('ag_reviews')->insert([
            'case_id' => $courtCase->case_id,
            'submitted_by' => $this->lawyer->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => 'approved',
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function appealPayload(CourtCase $courtCase, string $party): array
    {
        return [
            'case_id' => $courtCase->case_id,
            'appeal_case_number' => 'APP-' . uniqid(),
            'filing_date_type' => $party,
            'filing_date_value' => now()->toDateString(),
            'court_outcome' => 'lose',
            'appeal_status' => 'pending',
        ];
    }

    public function test_republic_appeal_requires_ag_confirmed_grounds_but_defence_appeal_does_not(): void
    {
        $courtCase = $this->makeCourtCase();
        $this->approveByAg($courtCase);

        // Republic (Appellant) without a confirmed assessment -> blocked.
        $this->actingAs($this->lawyer)
            ->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'court'))
            ->assertSessionHasErrors('filing_date_type');
        $this->assertDatabaseMissing('appeal_details', ['case_id' => $courtCase->case_id]);

        // Defence appeal -> no grounds needed, only the Registry/AG
        // allocation of the accused's appeal (procedure 15(3)).
        \App\Models\OAG\Crime\AppealNotice::create([
            'case_id' => $courtCase->case_id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'allocated', 'registered_by' => $this->lawyer->id, 'allocated_lawyer_id' => $this->lawyer->id,
            'allocated_by' => $this->lawyer->id, 'allocated_at' => now(),
        ]);
        $this->actingAs($this->lawyer)
            ->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'defendant'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeal_details', ['case_id' => $courtCase->case_id, 'filing_date_source' => 'defendant']);

        // After the AG confirms grounds, the Republic's appeal goes through.
        $this->confirmAssessment($courtCase, hasGrounds: true);
        $this->actingAs($this->lawyer)
            ->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'court'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeal_details', ['case_id' => $courtCase->case_id, 'filing_date_source' => 'court']);
    }

    public function test_confirmed_no_grounds_does_not_unlock_republic_appeal(): void
    {
        $courtCase = $this->makeCourtCase();
        $this->approveByAg($courtCase);
        $this->confirmAssessment($courtCase, hasGrounds: false);

        // Case is closed by then, so the existing "actionable" rule also applies;
        // either way no Republic appeal is recorded.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'court'));
        $this->assertDatabaseMissing('appeal_details', ['case_id' => $courtCase->case_id]);
    }

    public function test_judgment_and_transcript_can_be_uploaded_replaced_and_downloaded(): void
    {
        Storage::fake('local');
        $courtCase = $this->makeCourtCase();

        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.store'), [
            'court_case_id' => $courtCase->id,
            'has_grounds' => '1',
            'grounds' => ['Misdirection'],
            'judgment_file' => UploadedFile::fake()->create('judgment.pdf', 200, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->assertSame('judgment.pdf', $assessment->judgment_file_name);
        Storage::disk('local')->assertExists($assessment->judgment_file_path);
        $this->assertNull($assessment->transcript_file_path, 'uploads are optional');

        // HOD and AG can download what the lawyer studied.
        $this->actingAs($this->hod)->get(route('crime.appeal-assessments.document', [$assessment->id, 'judgment']))->assertOk();
        $this->actingAs($this->ag)->get(route('crime.appeal-assessments.document', [$assessment->id, 'judgment']))->assertOk();
        $this->actingAs($this->ag)->get(route('crime.appeal-assessments.document', [$assessment->id, 'transcript']))->assertNotFound();

        // Replacing deletes the old file.
        $oldPath = $assessment->judgment_file_path;
        $this->actingAs($this->lawyer)->put(route('crime.appeal-assessments.update', $assessment->id), [
            'has_grounds' => '1',
            'grounds' => ['Misdirection'],
            'judgment_file' => UploadedFile::fake()->create('judgment-v2.pdf', 100, 'application/pdf'),
            'transcript_file' => UploadedFile::fake()->create('transcript.docx', 100),
        ])->assertSessionHasNoErrors();
        $assessment->refresh();
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertSame('judgment-v2.pdf', $assessment->judgment_file_name);
        $this->assertSame('transcript.docx', $assessment->transcript_file_name);

        // Only PDF/Word accepted.
        $this->actingAs($this->lawyer)->put(route('crime.appeal-assessments.update', $assessment->id), [
            'has_grounds' => '1',
            'grounds' => ['Misdirection'],
            'judgment_file' => UploadedFile::fake()->create('photo.exe', 10),
        ])->assertSessionHasErrors('judgment_file');
    }

    public function test_legacy_appeal_grounds_text_is_read_only(): void
    {
        $courtCase = $this->makeCourtCase();
        $appealId = DB::table('appeal_details')->insertGetId([
            'case_id' => $courtCase->case_id,
            'appeal_case_number' => 'APP-' . uniqid(),
            'appeal_status' => 'pending',
            'filing_date_source' => 'defendant',
            'appeal_grounds' => 'Legacy free-text grounds',
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->lawyer)->get(route('crime.appeal.edit', $appealId))
            ->assertOk()
            ->assertSee('Legacy free-text grounds')
            ->assertDontSee('name="appeal_grounds"', false);

        $this->actingAs($this->lawyer)->put(route('crime.appeal.update', $appealId), [
            'appeal_status' => 'pending',
            'appeal_grounds' => 'Overwritten',
        ]);
        $this->assertSame('Legacy free-text grounds', DB::table('appeal_details')->where('id', $appealId)->value('appeal_grounds'));
    }
}

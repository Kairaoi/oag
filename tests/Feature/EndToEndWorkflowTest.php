<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\AppealNotice;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\PoliceReturn;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Drives whole cases through the Criminal Prosecution Division procedure
 * using only the real HTTP actions, and at each step checks who may act,
 * who may not, the resulting status, and the actor's Crime Board reminder.
 */
class EndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $dpp;
    private User $allocator;
    private User $lawyer;
    private User $lawyer2;
    private User $ag;
    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->allocator = User::factory()->create()->givePermissionTo(['Allocate:Case', 'Reallocate:Case']);
        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->lawyer2 = User::factory()->create()->assignRole('user');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->outsider = User::factory()->create();
    }

    // ------------------------------------------------------------------ helpers

    private function caseStatus(CriminalCase $case): string
    {
        $this->actingAs($this->dpp);
        return app(CriminalCaseRepository::class)->getForDataTable('')->firstWhere('id', $case->id)->case_status;
    }

    private function row(CriminalCase $case, User $as): object
    {
        $this->actingAs($as);
        return app(CriminalCaseRepository::class)->getForDataTable('')->firstWhere('id', $case->id);
    }

    private function boardShows(User $user, string $text): void
    {
        $this->actingAs($user)->get(route('crime.boards.index'))->assertOk()->assertSee($text);
    }

    /** Each of these users is refused (403) for the request. */
    private function refused(array $users, string $method, string $url, array $data = []): void
    {
        foreach ($users as $user) {
            $this->actingAs($user)->call($method, $url, $data)->assertForbidden();
        }
    }

    /** Steps 1-4 and acceptance: registered, allocated, accepted. */
    private function registerAllocateAccept(string $name): CriminalCase
    {
        $island = DB::table('islands')->value('id');

        // 1-2. Only the law clerk registers.
        $data = ['case_file_number' => 'E2E-' . uniqid(), 'case_name' => $name,
            'date_file_received' => now()->subMonth()->toDateString(), 'island_id' => $island];
        $this->refused([$this->dpp, $this->lawyer, $this->ag, $this->allocator], 'POST', route('crime.criminalCase.store'), $data);
        $this->actingAs($this->registrar)->post(route('crime.criminalCase.store'), $data)->assertSessionHasNoErrors();
        $case = CriminalCase::where('case_file_number', $data['case_file_number'])->firstOrFail();
        $this->assertSame('Pending Allocation', $this->caseStatus($case));
        $this->assertNull($case->lawyer_id);
        $this->boardShows($this->dpp, 'Cases to allocate to a lawyer');

        // 3-4. The DPP allocates (lawyers, Registrar and AG cannot).
        $alloc = ['to_lawyer_id' => $this->lawyer->id, 'reallocation_date' => now()->toDateString(), 'reallocation_reason' => ''];
        $this->refused([$this->lawyer, $this->registrar, $this->ag], 'POST', route('crime.criminalCase.allocateLawyer', $case->id), $alloc);
        $this->actingAs($this->dpp)->post(route('crime.criminalCase.allocateLawyer', $case->id), $alloc)->assertRedirect();
        $this->assertSame('Allocated', $this->caseStatus($case));
        $this->boardShows($this->lawyer, 'Cases allocated to you to accept or reject');

        // Only the allocated lawyer accepts.
        $this->refused([$this->lawyer2, $this->dpp, $this->registrar], 'POST', route('crime.criminalCase.accept', $case->id));
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.accept', $case->id))->assertRedirect();
        $this->assertSame('Under Review', $this->caseStatus($case));

        return $case->fresh();
    }

    private function review(CriminalCase $case, string $evidence, string $recommendation): void
    {
        $data = ['case_id' => $case->id, 'evidence_status' => $evidence, 'review_date' => now()->toDateString()];
        if ($evidence === 'sufficient_evidence') {
            $data['offence_particulars'] = 'Particulars of the offence.';
            $data['offences'] = [['offence_name' => 'E2E offence ' . uniqid(), 'category_id' => DB::table('offence_categories')->value('id')]];
        } else {
            $data['reason_for_closure_id'] = DB::table('reasons_for_closure')->value('id');
        }
        // The recommendation is part of the review and must fit the finding.
        $wrong = $evidence === 'sufficient_evidence' ? 'closure' : 'prosecute';
        $this->actingAs($this->lawyer)->post(route('crime.CaseReview.store'), $data + ['recommendation' => $wrong])->assertSessionHasErrors('recommendation');
        $this->actingAs($this->lawyer)->post(route('crime.CaseReview.store'), $data + ['recommendation' => $recommendation])->assertSessionHasNoErrors();
        $this->assertSame($recommendation, DB::table('case_reviews')->where('case_id', $case->id)->value('recommendation'));
        $this->assertSame('accepted', $case->fresh()->status, 'a review never closes the case by itself');
        $this->assertSame('Reviewed', $this->caseStatus($case));
        $this->boardShows($this->lawyer, 'Reviewed files to submit to the DPP');
    }

    /** Steps 5-10: lawyer -> DPP (one return) -> AG (one return) -> approval. */
    private function submitThroughDppAndAg(CriminalCase $case, string $recommendation): AgReview
    {
        // A prosecution must carry a draft charge (procedure step 8).
        $submit = fn () => $this->actingAs($this->lawyer)->post(route('crime.ag-reviews.store'), array_filter([
            'case_id' => $case->id, 'submitted_at' => now()->toDateString(), 'submission_notes' => 'Brief.',
            'charge_files' => $recommendation === 'prosecute'
                ? [\Illuminate\Http\UploadedFile::fake()->create('charge.pdf', 10, 'application/pdf')] : null,
        ]));
        $latest = fn () => AgReview::where('case_id', $case->id)->latest('id')->firstOrFail();

        // 5. Lawyer -> DPP (the recommendation comes from the Case Review).
        $submit()->assertSessionHasNoErrors();
        $round = $latest();
        $this->assertSame($recommendation, $round->recommendation);
        // While the file is with the DPP the review is locked, and only the
        // assigned lawyer could ever change it.
        $reviewId = DB::table('case_reviews')->where('case_id', $case->id)->value('id');
        $this->refused([$this->lawyer, $this->lawyer2], 'GET', route('crime.CaseReview.edit', $reviewId));
        $this->assertSame('With DPP', $this->caseStatus($case));
        $this->boardShows($this->dpp, 'Submissions to review');
        $this->refused([$this->lawyer, $this->ag, $this->registrar], 'POST', route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'forward']);
        $this->refused([$this->ag], 'GET', route('crime.ag-reviews.edit', $round->id));

        // 6. DPP returns to the lawyer, who resubmits; DPP forwards to the AG.
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'return', 'dpp_comments' => 'Revise.']);
        $this->assertSame('Returned for Revision', $this->caseStatus($case));
        $this->boardShows($this->lawyer, 'Returned for revision');
        $submit()->assertSessionHasNoErrors();
        $round = $latest();
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'forward']);
        $this->assertSame('Submitted to AG', $this->caseStatus($case));
        $this->boardShows($this->ag, 'Cases submitted for your approval');

        // 9. AG returns -> DPP -> lawyer -> DPP -> AG.
        $this->refused([$this->dpp, $this->lawyer], 'PUT', route('crime.ag-reviews.update', $round->id), ['ag_decision' => 'approved', 'decision_date' => now()->toDateString()]);
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round->id), [
            'ag_decision' => 'rejected', 'decision_date' => now()->toDateString(), 'ag_comments' => 'Amend.',
        ]);
        $this->assertSame('Returned by AG', $this->caseStatus($case));
        $this->boardShows($this->dpp, 'Returned by the AG');
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'return']);
        $this->assertSame('Returned for Revision', $this->caseStatus($case));
        $submit()->assertSessionHasNoErrors();
        $round = $latest();
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'forward']);

        // 10 / 11 / 12. AG approves (signing the charge for a prosecution).
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round->id), array_filter([
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(),
            'ag_signature' => $recommendation === 'prosecute' ? self::SIGNATURE : null,
        ]))->assertSessionHasNoErrors();

        // A decided round is locked.
        $this->refused([$this->ag], 'GET', route('crime.ag-reviews.edit', $round->id));
        $this->refused([$this->dpp], 'DELETE', route('crime.ag-reviews.destroy', $round->id));

        return $round->fresh();
    }

    private function returnToPolice(CriminalCase $case, string $reason): void
    {
        $this->refused([$this->lawyer, $this->dpp, $this->ag], 'POST', route('crime.police-returns.store'), ['case_id' => $case->id, 'date_returned' => now()->toDateString()]);
        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $case->id, 'date_returned' => now()->toDateString(), 'received_by' => 'Police officer',
        ])->assertRedirect(route('crime.police-returns.index'));

        $this->assertSame($reason, PoliceReturn::where('case_id', $case->id)->value('reason'));
        $this->assertSame('closed', $case->fresh()->status);
        $this->assertSame('Returned to Police', $this->caseStatus($case));
        $this->actingAs($this->ag)->get(route('crime.police-returns.datatables'))->assertOk()->assertSee($case->case_name);
    }

    private function courtCase(CriminalCase $case, string $verdict): CourtCase
    {
        // Can't file before Registry dispatch (checked by the caller's order) — then the lawyer records it.
        $this->actingAs($this->lawyer)->post(route('crime.court-cases.store'), [
            'case_id' => $case->id, 'charge_file_dated' => now()->subWeeks(3)->toDateString(),
            'high_court_case_number' => 'HC-' . uniqid(), 'verdict' => $verdict,
            'judgment_delivered_date' => now()->subDay()->toDateString(),
        ])->assertSessionHasNoErrors();

        return CourtCase::where('case_id', $case->id)->latest('id')->firstOrFail();
    }

    private function dispatch(CriminalCase $case): void
    {
        // The lawyer can't file the court case before the Registry dispatches.
        $this->actingAs($this->lawyer)->get(route('crime.CourtCase.create', $case->id))->assertForbidden();
        $this->boardShows($this->registrar, 'AG-approved cases to dispatch');
        $this->refused([$this->lawyer, $this->dpp], 'POST', route('crime.registry-dispatches.store'), ['case_id' => $case->id, 'date_dispatched' => now()->toDateString(), 'dispatched_to' => 'High Court Registry']);
        $this->actingAs($this->registrar)->post(route('crime.registry-dispatches.store'), [
            'case_id' => $case->id, 'date_dispatched' => now()->toDateString(), 'dispatched_to' => 'High Court Registry',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Dispatched', $this->caseStatus($case));
    }

    // ------------------------------------------------------------------ routes

    /** Prosecute -> won -> accused appeals (AG allocates) -> appeal dismissed -> file returned to Police. */
    public function test_route_1_prosecution_won_accused_appeals_file_returned(): void
    {
        $case = $this->registerAllocateAccept('Republic vs Route One');
        $this->review($case, 'sufficient_evidence', 'prosecute');
        $review = $this->submitThroughDppAndAg($case, 'prosecute');
        $this->assertNotNull($review->charge_signed_at);
        $this->assertSame('AG Approved', $this->caseStatus($case));
        $this->refused([$this->registrar], 'GET', route('crime.PoliceReturn.create', $case->id)); // not a police return

        $this->dispatch($case);
        $court = $this->courtCase($case, 'guilty');
        $this->assertSame('Judgment — Won', $this->caseStatus($case));

        // 15(2) judgment copies, by the law clerk only.
        $this->boardShows($this->registrar, 'Judgments to copy');
        $this->refused([$this->lawyer], 'POST', route('crime.court-cases.judgment-copies', $court->id), ['judgment_copies_distributed_at' => now()->toDateString()]);
        $this->actingAs($this->registrar)->post(route('crime.court-cases.judgment-copies', $court->id), ['judgment_copies_distributed_at' => now()->toDateString()])->assertRedirect();

        // Won and nothing running -> the Registrar could return it now.
        $this->assertTrue($this->row($case, $this->registrar)->can_return_after_judgment);

        // 15(3) the accused appeals: Registrar records, AG allocates.
        $defence = ['case_id' => $case->id, 'appeal_case_number' => 'CA-' . uniqid(), 'filing_date_type' => 'defendant',
            'filing_date_value' => now()->toDateString(), 'court_outcome' => 'win', 'appeal_status' => 'pending'];
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $defence)->assertSessionHasErrors('filing_date_type');
        $this->refused([$this->lawyer, $this->dpp], 'POST', route('crime.appeal-notices.store'), ['case_id' => $case->id, 'court_case_id' => $court->id, 'received_date' => now()->toDateString()]);
        $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
            'case_id' => $case->id, 'court_case_id' => $court->id, 'received_date' => now()->toDateString(),
        ])->assertRedirect();
        $notice = AppealNotice::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('Appeal Lodged by Accused', $this->caseStatus($case));
        $this->assertFalse($this->row($case, $this->registrar)->can_return_after_judgment, 'not while the appeal is unhandled');
        $this->boardShows($this->ag, 'Appeals by the accused to allocate');
        $this->refused([$this->dpp, $this->lawyer], 'POST', route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->lawyer->id]);
        $this->actingAs($this->ag)->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->lawyer->id])->assertRedirect();
        $this->assertSame('Appeal Allocated', $this->caseStatus($case));
        $this->boardShows($this->lawyer, 'Appeals by the accused allocated to you');

        // The lawyer records the defence appeal; it is later dismissed.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $defence)->assertSessionHasNoErrors();
        $this->assertSame('Appealed', $this->caseStatus($case));
        $appealId = DB::table('appeal_details')->where('case_id', $case->id)->value('id');
        $this->actingAs($this->lawyer)->put(route('crime.appeal.update', $appealId), [
            'appeal_status' => 'dismissed', 'appeal_decision' => 'Appeal dismissed.', 'appeal_decision_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        // 15(1) won -> Registrar returns the file to the Police; closed.
        $this->assertTrue($this->row($case, $this->registrar)->can_return_after_judgment);
        $this->returnToPolice($case, 'judgment_won');
    }

    /** Insufficient evidence -> closure recommended -> AG approves -> returned to Police (step 11). */
    public function test_route_2_insufficient_evidence_returned_to_police(): void
    {
        $case = $this->registerAllocateAccept('Republic vs Route Two');
        $this->review($case, 'insufficient_evidence', 'closure');
        $this->submitThroughDppAndAg($case, 'closure');
        $this->assertSame('Approved — Return to Police', $this->caseStatus($case));
        $this->boardShows($this->registrar, 'AG-approved files to return to the Police');
        $this->refused([$this->registrar], 'GET', route('crime.RegistryDispatch.create', $case->id)); // not for court
        $this->returnToPolice($case, 'closure');
    }

    /** Magistrate's Court recommendation -> AG approves -> returned to Police to prosecute (step 12). */
    public function test_route_3_magistrates_court_returned_to_police(): void
    {
        $case = $this->registerAllocateAccept('Republic vs Route Three');
        $this->review($case, 'sufficient_evidence', 'magistrates_police');
        $this->submitThroughDppAndAg($case, 'magistrates_police');
        $this->returnToPolice($case, 'magistrates_police');
    }

    /** Prosecute -> lost -> AG advises appeal -> DPP passes to lawyer -> appeal lodged -> outcome -> DPP closes (step 16). */
    public function test_route_4_lost_ag_advises_appeal_then_closed(): void
    {
        $case = $this->registerAllocateAccept('Republic vs Route Four');
        $this->review($case, 'sufficient_evidence', 'prosecute');
        $this->submitThroughDppAndAg($case, 'prosecute');
        $this->dispatch($case);
        $court = $this->courtCase($case, 'not_guilty');
        $this->assertSame('Judgment — Lost', $this->caseStatus($case));
        $this->assertFalse($this->row($case, $this->registrar)->can_return_after_judgment, 'a lost case is not returned as won');

        // 16(1) only the AG advises.
        $this->boardShows($this->ag, 'Lost cases — consider advising an appeal');
        $this->refused([$this->lawyer, $this->dpp], 'POST', route('crime.appeal-assessments.advise.store', $court->id), ['grounds' => ['x']]);
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $court->id), ['grounds' => ['Misdirection on identification']])->assertRedirect();
        $assessment = AppealAssessment::where('court_case_id', $court->id)->firstOrFail();

        // Republic appeal blocked until the DPP passes it on.
        $republic = ['case_id' => $case->id, 'appeal_case_number' => 'RA-' . uniqid(), 'filing_date_type' => 'court',
            'filing_date_value' => now()->toDateString(), 'court_outcome' => 'lose', 'appeal_status' => 'pending'];
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $republic)->assertSessionHasErrors('filing_date_type');
        $this->assertFalse($this->row($case, $this->dpp)->can_close);

        // 16(2) the DPP passes the file to the lawyer.
        $this->boardShows($this->dpp, 'AG advised an appeal');
        $this->refused([$this->lawyer, $this->ag], 'POST', route('crime.appeal-assessments.dpp-pass', $assessment->id));
        $this->actingAs($this->dpp)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id))->assertRedirect();
        $this->boardShows($this->lawyer, 'Appeals advised by the AG');

        // The lawyer lodges the appeal; after the ruling records the outcome.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $republic)->assertSessionHasNoErrors();
        $this->assertSame('Appealed', $this->caseStatus($case));
        $this->assertFalse($this->row($case, $this->dpp)->can_close, 'not while the appeal is pending');
        $this->actingAs($this->lawyer)->put(route('crime.appeal.update', DB::table('appeal_details')->where('case_id', $case->id)->value('id')), [
            'appeal_status' => 'dismissed', 'appeal_decision' => 'Appeal dismissed.', 'appeal_decision_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();
        $ground = $assessment->grounds()->first();
        $this->actingAs($this->lawyer)->put(route('crime.appeal-assessments.outcome.update', $assessment->id), [
            'appeal_outcome' => 'dismissed', 'appeal_outcome_date' => now()->toDateString(),
            'findings' => [$ground->id => ['court_finding' => 'rejected', 'court_principles' => 'Identification evidence was adequate.']],
        ])->assertRedirect();

        // Finished -> only the DPP closes it.
        $this->assertTrue($this->row($case, $this->dpp)->can_close);
        $this->refused([$this->lawyer, $this->ag, $this->registrar], 'POST', route('crime.criminalCase.close.store', $case->id), ['closed_at' => now()->toDateString(), 'closure_notes' => 'Done']);
        $this->actingAs($this->dpp)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'Appeal dismissed.',
        ])->assertRedirect();
        $this->assertSame('Closed', $this->caseStatus($case));
    }

    /** The lawyer rejects the allocation; the Allocator reallocates; the new lawyer accepts. */
    public function test_route_5_rejected_and_reallocated(): void
    {
        $case = $this->registerAllocateAccept('Republic vs Route Five');
        // Put it back to allocated to test rejection from a fresh allocation.
        $case->update(['status' => 'allocated']);

        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.reject', $case->id), [])->assertSessionHasErrors('rejection_reason');
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.reject', $case->id), ['rejection_reason' => 'Conflict of interest'])->assertRedirect();
        $this->assertSame('Rejected', $this->caseStatus($case));
        $this->boardShows($this->allocator, 'Rejected cases to reallocate');

        $realloc = ['to_lawyer_id' => $this->lawyer2->id, 'reallocation_reason' => 'Conflict', 'reallocation_date' => now()->toDateString()];
        $this->refused([$this->lawyer, $this->registrar, $this->ag], 'POST', route('crime.criminalCase.reallocate', $case->id), $realloc);
        $this->actingAs($this->allocator)->post(route('crime.criminalCase.reallocate', $case->id), $realloc)->assertRedirect();
        $this->assertSame($this->lawyer2->id, (int) $case->fresh()->lawyer_id);
        $this->assertDatabaseHas('case_reallocations', ['case_id' => $case->id, 'to_lawyer_id' => $this->lawyer2->id]);

        $this->refused([$this->lawyer], 'POST', route('crime.criminalCase.accept', $case->id));
        $this->actingAs($this->lawyer2)->post(route('crime.criminalCase.accept', $case->id))->assertRedirect();
        $this->assertSame('accepted', $case->fresh()->status);
    }

    /** Pages every role opens along the way render without errors. */
    public function test_every_role_can_open_its_pages(): void
    {
        $pages = ['crime.boards.index', 'crime.criminalCase.index', 'crime.ag-reviews.index', 'crime.police-returns.index', 'crime.appeal-notices.index', 'crime.registry-dispatches.index'];
        foreach ([$this->registrar, $this->dpp, $this->allocator, $this->lawyer, $this->ag] as $user) {
            foreach ($pages as $page) {
                $this->actingAs($user)->get(route($page))->assertOk();
            }
        }
        $this->actingAs($this->outsider)->get(route('crime.criminalCase.create'))->assertForbidden();
    }
}

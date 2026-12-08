<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\PoliceReturn;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Criminal Prosecution Division procedure, steps 5-12:
 * lawyer -> DPP (back and forth) -> AG -> Registry files the charge, or
 * returns the file to the Police (insufficient evidence / Magistrate's Court).
 */
class ProsecutionProcedureTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $dpp;
    private User $ag;
    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->registrar = User::factory()->create()->assignRole('registrar');
    }

    private function reviewedCase(string $evidence, ?string $recommendation = null): CriminalCase
    {
        $recommendation ??= $evidence === 'sufficient_evidence' ? 'prosecute' : 'closure';
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Procedure',
            'date_file_received' => now()->subMonth(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->registrar->id,
        ]);
        DB::table('case_reviews')->insert([
            'case_id' => $case->id,
            'evidence_status' => $evidence,
            'recommendation' => $recommendation,
            'review_date' => now()->toDateString(),
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $case;
    }

    private function submit(CriminalCase $case, string $recommendation, array $extra = [])
    {
        return $this->actingAs($this->lawyer)->post(route('crime.ag-reviews.store'), $extra + [
            'case_id' => $case->id,
            'submitted_at' => now()->toDateString(),
            'submission_notes' => 'Brief for the DPP and AG.',
        ]);
    }

    private function latest(CriminalCase $case): AgReview
    {
        return AgReview::where('case_id', $case->id)->latest('id')->firstOrFail();
    }

    private function label(CriminalCase $case, User $as): string
    {
        $this->actingAs($as);
        return app(CriminalCaseRepository::class)->getForDataTable('')->firstWhere('id', $case->id)->case_status;
    }

    public function test_prosecution_goes_lawyer_dpp_ag_and_back_through_the_dpp(): void
    {
        $case = $this->reviewedCase('sufficient_evidence');

        // 5. Lawyer submits brief and charge to the DPP. A prosecution needs a charge.
        $this->submit($case, 'prosecute')->assertSessionHasErrors('charge_files');
        $this->submit($case, 'prosecute', [
            'charge_files' => [
                UploadedFile::fake()->create('charge-count1.pdf', 10, 'application/pdf'),
                UploadedFile::fake()->create('charge-count2.docx', 10),
            ],
            'brief_files' => [
                UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf'),
                UploadedFile::fake()->create('witness-statements.pdf', 10, 'application/pdf'),
            ],
        ])->assertRedirect();
        $round1 = $this->latest($case);
        $this->assertSame(AgReview::STATUS_PENDING_DPP, $round1->status);

        // The DPP's notification opens the submission itself, not just the case.
        $feed = $this->actingAs($this->dpp)->getJson(route('notifications.index'))->assertOk()->json();
        $this->assertSame(1, $feed['unread_count']);
        $this->assertSame(route('crime.ag-reviews.show', $round1->id), $feed['notifications'][0]['url']);
        $this->actingAs($this->dpp)->get(route('home'))->assertOk()
            ->assertSee('.navbar-utility { position: relative; z-index: 1030; }', false);
        $this->assertCount(2, $round1->documentsOf('charge'));
        $this->assertCount(2, $round1->documentsOf('brief'));
        $this->assertSame('With DPP', $this->label($case, $this->dpp));

        // The lawyer can't skip the DPP, and the AG can't decide yet.
        $this->actingAs($this->lawyer)->post(route('crime.ag-reviews.dpp-decision', $round1->id), ['action' => 'forward'])->assertForbidden();
        $this->actingAs($this->ag)->get(route('crime.ag-reviews.edit', $round1->id))->assertForbidden();

        // 6. DPP returns it to the lawyer (back and forth).
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round1->id), ['action' => 'return'])
            ->assertSessionHasErrors('dpp_comments');
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round1->id), [
            'action' => 'return', 'dpp_comments' => 'Tighten the particulars.',
        ])->assertRedirect();
        $this->assertSame(AgReview::STATUS_RETURNED, $round1->fresh()->status);
        $this->assertSame('Returned for Revision', $this->label($case, $this->lawyer));

        // Lawyer resubmits: the previous documents come forward (one charge
        // dropped, a revised one added); each round keeps its own copies.
        $this->actingAs($this->lawyer)->get(route('crime.AgReview.create', $case->id))
            ->assertOk()->assertSee('Documents from your previous submission')->assertSee('charge-count1.pdf');
        $keep = $round1->documents->reject(fn ($d) => $d->original_name === 'charge-count2.docx')->pluck('id')->all();
        $this->submit($case, 'prosecute', [
            'keep_documents' => $keep,
            'charge_files' => [UploadedFile::fake()->create('charge-count2-amended.docx', 10)],
        ])->assertRedirect();
        $round2 = $this->latest($case);
        $this->assertEqualsCanonicalizing(
            ['charge-count1.pdf', 'charge-count2-amended.docx'],
            $round2->documentsOf('charge')->pluck('original_name')->all()
        );
        $this->assertCount(2, $round2->documentsOf('brief'));
        $this->assertCount(4, $round1->fresh()->documents, 'the earlier round keeps its record');
        $this->assertNotSame($round1->documentsOf('charge')->first()->path, $round2->documentsOf('charge')->first()->path);
        Storage::disk('local')->assertExists($round2->documentsOf('charge')->first()->path);

        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round2->id), ['action' => 'forward'])->assertRedirect();
        $this->assertSame(AgReview::STATUS_PENDING_AG, $round2->fresh()->status);

        // The AG's submissions page leads with what waits for a decision;
        // the DPP's queue is clear; another lawyer sees none of it.
        $this->actingAs($this->ag)->get(route('crime.ag-reviews.index'))->assertOk()
            ->assertSee('Waiting for your decision')->assertSee('Review and decide')
            ->assertSee(route('crime.ag-reviews.edit', $round2->id), false);
        $this->actingAs($this->dpp)->get(route('crime.ag-reviews.index'))->assertOk()
            ->assertSee('Waiting for your review')->assertSee('Nothing is waiting on you.');
        $this->assertCount(1, $this->actingAs($this->ag)->getJson(route('crime.ag-reviews.datatables', ['stage' => 'pending_ag']))->json('data'));
        $this->assertCount(0, $this->actingAs($this->ag)->getJson(route('crime.ag-reviews.datatables', ['stage' => 'approved']))->json('data'));
        $outsider = User::factory()->create()->assignRole('user');
        $this->assertCount(0, $this->actingAs($outsider)->getJson(route('crime.ag-reviews.datatables'))->json('data'));
        $this->assertGreaterThan(0, count($this->actingAs($this->lawyer)->getJson(route('crime.ag-reviews.datatables'))->json('data')));
        $this->assertSame('Submitted to AG', $this->label($case, $this->ag));

        // 9. AG returns it with comments -> to the DPP -> to the lawyer.
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round2->id), [
            'ag_decision' => 'rejected', 'decision_date' => now()->toDateString(),
        ])->assertSessionHasErrors('ag_comments');
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round2->id), [
            'ag_decision' => 'rejected', 'decision_date' => now()->toDateString(), 'ag_comments' => 'Add the second count.',
        ])->assertRedirect();
        $this->assertSame(AgReview::STATUS_RETURNED_BY_AG, $round2->fresh()->status);
        $this->assertSame('Returned by AG', $this->label($case, $this->dpp));
        $this->submit($case, 'prosecute', ['keep_documents' => $round2->documents->pluck('id')->all()])->assertForbidden(); // still with the DPP

        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round2->id), ['action' => 'forward'])
            ->assertSessionHasErrors('action'); // only "return" after an AG return
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round2->id), ['action' => 'return'])->assertRedirect();
        $this->assertSame(AgReview::STATUS_RETURNED, $round2->fresh()->status);

        // 10. Final round: AG approves and signs the charge.
        $this->submit($case, 'prosecute', ['keep_documents' => $round2->documents->pluck('id')->all()])->assertRedirect();
        $round3 = $this->latest($case);
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round3->id), ['action' => 'forward']);
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round3->id), [
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(),
        ])->assertSessionHasErrors(['ag_signature' => 'Sign the charge before approving.']);
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round3->id), [
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(),
            'ag_signature' => 'data:image/png;base64,'.base64_encode('not an image'),
        ])->assertSessionHasErrors(['ag_signature' => 'The signature could not be read. Clear it and sign again.']);
        // No saved signature yet, so "use saved" alone is not enough.
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round3->id), [
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(), 'use_saved_signature' => '1',
        ])->assertSessionHasErrors('ag_signature');
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round3->id), [
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(),
            'ag_signature' => self::SIGNATURE, 'remember_signature' => '1',
            'signed_charge_file' => UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf'),
        ])->assertRedirect();
        $round3->refresh();
        $this->assertSame(AgReview::STATUS_APPROVED, $round3->status);
        $this->assertNotNull($round3->charge_signed_at);
        $this->assertTrue($round3->isSigned());
        $this->assertSame($this->ag->id, $round3->ag_signed_by);
        $this->assertSame(self::SIGNATURE, $round3->signatureDataUri());
        $this->assertNotNull($this->ag->fresh()->signature_path, 'remembered for next time');
        $this->assertTrue($round3->hasDocument('signed_charge'));
        $this->assertCount(2, $round3->documentsOf('charge'), 'carried into the final round');
        $this->assertSame('AG Approved', $this->label($case, $this->registrar));

        // The Registry can download the signed charge and file it in court,
        // but this is not a file to return to the Police.
        $signed = $round3->documentsOf('signed_charge')->first();
        $this->actingAs($this->registrar)->get(route('crime.ag-reviews.download', [$round3->id, $signed->id]))->assertOk();
        // A document id only downloads through its own submission.
        $this->actingAs($this->registrar)->get(route('crime.ag-reviews.download', [$round1->id, $signed->id]))->assertNotFound();
        $this->actingAs($this->registrar)->get(route('crime.RegistryDispatch.create', $case->id))->assertOk();
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $case->id))->assertForbidden();
    }

    public function test_insufficient_evidence_needs_ag_approval_then_registry_returns_the_file(): void
    {
        $case = $this->reviewedCase('insufficient_evidence');

        // The recommendation is part of the Case Review and must fit the
        // finding: prosecution doesn't fit insufficient evidence.
        $reviewId = DB::table('case_reviews')->where('case_id', $case->id)->value('id');
        $update = fn (array $extra) => $this->actingAs($this->lawyer)->put(route('crime.CaseReview.update', $reviewId), $extra + [
            'case_id' => $case->id, 'action_type' => 'review', 'evidence_status' => 'insufficient_evidence',
            'review_date' => now()->toDateString(), 'reason_for_closure_id' => DB::table('reasons_for_closure')->value('id'),
        ]);
        $update(['recommendation' => 'further_investigation'])->assertSessionHasErrors('recommendation');
        $update(['recommendation' => 'prosecute'])->assertSessionHasErrors('recommendation');
        $update(['recommendation' => 'closure'])->assertSessionHasNoErrors();
        // Recording insufficient evidence doesn't close the case.
        $this->assertSame('accepted', $case->fresh()->status);
        $this->assertSame('closure', DB::table('case_reviews')->where('id', $reviewId)->value('recommendation'));

        $this->submit($case, 'closure')->assertRedirect();
        $review = $this->latest($case);
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $review->id), ['action' => 'forward']);
        // No charge to sign for a closure.
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $review->id), [
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame('Approved — Return to Police', $this->label($case, $this->registrar));

        // Not a case to dispatch to court; the Registry returns it to the Police.
        $this->actingAs($this->registrar)->get(route('crime.RegistryDispatch.create', $case->id))->assertForbidden();
        $this->actingAs($this->lawyer)->get(route('crime.PoliceReturn.create', $case->id))->assertForbidden();
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $case->id))->assertOk()->assertSee('Record return and close file');
        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $case->id,
            'date_returned' => now()->toDateString(),
            'received_by' => 'Sgt. Teaote',
        ])->assertRedirect(route('crime.police-returns.index'));

        $return = PoliceReturn::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('closure', $return->reason);
        $this->assertSame('closed', $case->fresh()->status);
        $this->assertNotNull($case->fresh()->closed_at);
        $this->assertSame('Returned to Police', $this->label($case, $this->registrar));

        // Recorded once; listed in the Registry's record of returned files.
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $case->id))->assertForbidden();
        $this->actingAs($this->ag)->get(route('crime.police-returns.index'))->assertOk()->assertSee('Sgt. Teaote');
        $this->actingAs($this->ag)->get(route('crime.police-returns.show', $return->id))->assertOk()->assertSee('File closed');
    }

    /** Each finding has one meaning, and nothing reads as returned or closed before approval. */
    public function test_each_finding_fills_in_its_recommendation_and_stays_reviewed(): void
    {
        foreach (['insufficient_evidence' => 'closure', 'returned_to_police' => 'further_investigation'] as $finding => $recommendation) {
            $case = $this->reviewedCase($finding, $recommendation);
            DB::table('case_reviews')->where('case_id', $case->id)->delete();
            $this->actingAs($this->lawyer)->post(route('crime.CaseReview.store'), [
                'case_id' => $case->id, 'evidence_status' => $finding, 'review_date' => now()->toDateString(),
                'reason_for_closure_id' => DB::table('reasons_for_closure')->value('id'),
            ])->assertSessionHasNoErrors();

            $this->assertSame($recommendation, DB::table('case_reviews')->where('case_id', $case->id)->value('recommendation'));
            $this->assertSame('Reviewed', $this->label($case, $this->lawyer));
            $this->get(route('crime.AgReview.create', $case->id))->assertOk();
        }
    }

    /** An older review's recommendation is never flipped: it decides the finding shown when editing. */
    public function test_older_mismatched_review_is_checked_before_submitting(): void
    {
        $case = $this->reviewedCase('insufficient_evidence', 'further_investigation');
        $edit = route('crime.CaseReview.edit', DB::table('case_reviews')->where('case_id', $case->id)->value('id'));

        $this->actingAs($this->lawyer)->get(route('crime.AgReview.create', $case->id))->assertRedirect($edit);
        $this->get($edit)->assertOk()->assertSee('Check the finding, recommendation and reason')
            ->assertSee('<option value="returned_to_police" selected>More investigation needed</option>', false);
    }

    public function test_still_reviewing_is_not_shown_as_reviewed(): void
    {
        $case = $this->reviewedCase('pending_review', 'prosecute');
        $this->assertSame('Under Review', $this->label($case, $this->lawyer));
        $this->actingAs($this->lawyer)->get(route('crime.boards.index'))->assertOk()
            ->assertSee('Accepted cases awaiting your case review')->assertDontSee('Reviewed files to submit to the DPP');
    }

    public function test_still_reviewing_keeps_notes_and_draft_charges(): void
    {
        $case = $this->reviewedCase('pending_review', 'prosecute');
        DB::table('case_reviews')->where('case_id', $case->id)->delete();
        $base = ['case_id' => $case->id, 'review_date' => now()->toDateString()];
        $half = ['offence_name' => 'Draft theft', 'category_id' => '', 'particulars' => 'Took a bicycle.'];

        // A half-typed charge and a blank row are fine for a draft.
        $this->actingAs($this->lawyer)->post(route('crime.CaseReview.store'), $base + [
            'evidence_status' => 'pending_review', 'progress_notes' => 'Waiting for the medical report.',
            'offences' => [3 => $half, 5 => ['offence_name' => '', 'category_id' => '']],
        ])->assertSessionHasNoErrors();
        $review = \App\Models\OAG\Crime\CaseReview::where('case_id', $case->id)->firstOrFail();
        $this->assertCount(1, $review->draft_offences);
        $this->assertSame(0, $case->offences()->count(), 'a draft charge is not on the case');
        $this->get(route('crime.CaseReview.edit', $review->id))->assertOk()
            ->assertSee('Waiting for the medical report.')->assertSee('Draft theft')->assertSee('Took a bicycle.');
        $this->get(route('crime.CaseReview.datatables'))->assertOk()->assertDontSee('medical report')->assertDontSee('Draft theft');

        // A leftover half-typed charge does not block another finding.
        $this->put(route('crime.CaseReview.update', $review->id), $base + [
            'action_type' => 'review', 'evidence_status' => 'insufficient_evidence', 'offences' => [$half],
            'reason_for_closure_id' => DB::table('reasons_for_closure')->value('id'),
        ])->assertSessionHasNoErrors();

        // Finishing needs complete charges; they then go on the case.
        $finish = fn (array $row) => $this->put(route('crime.CaseReview.update', $review->id), $base + [
            'action_type' => 'review', 'evidence_status' => 'sufficient_evidence', 'recommendation' => 'prosecute', 'offences' => [$row],
        ]);
        $finish($half)->assertSessionHasErrors('offences.0.category_id');
        $finish(['category_id' => DB::table('offence_categories')->value('id')] + $half)->assertSessionHasNoErrors();
        $this->assertSame(1, $case->offences()->count());
        $this->assertNull($review->fresh()->draft_offences);
        $this->assertSame('Waiting for the medical report.', $review->fresh()->progress_notes);
    }

    /** At 9:31 in the morning in Tarawa it is still yesterday in UTC. */
    public function test_mornings_accept_todays_tarawa_date(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-06 21:31', 'UTC'));
        $this->actingAs($this->registrar)->get(route('crime.criminalCase.create'))->assertOk()->assertSee('max="2026-12-07"', false);
        $register = fn (string $date) => $this->post(route('crime.criminalCase.store'), ['date_file_received' => $date]);
        $register('2026-12-07')->assertSessionDoesntHaveErrors('date_file_received');
        $register('2026-12-08')->assertSessionHasErrors('date_file_received');

        // Steps done the same morning are not flagged as out of order.
        $case = $this->reviewedCase('insufficient_evidence');
        $case->update(['date_file_received' => '2026-12-07', 'date_of_allocation' => '2026-12-07']);
        DB::table('cases')->where('id', $case->id)->update(['accepted_at' => now()]);
        DB::table('case_reviews')->where('case_id', $case->id)->update(['review_date' => '2026-12-07 09:31']);
        $this->submit($case, 'closure', ['submitted_at' => '2026-12-07'])->assertRedirect();
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $this->latest($case)->id), ['action' => 'return', 'dpp_comments' => 'Revise.'])
            ->assertSessionHasNoErrors();
        $this->get(route('crime.caseTimeline', $case->id))->assertOk()->assertSee('Returned by DPP')->assertDontSee('Check date');
    }

    public function test_reason_must_fit_the_finding_and_is_shown_to_the_dpp_and_ag(): void
    {
        $settled = DB::table('reasons_for_closure')->where('reason_description', 'Case resolved out of court')->value('id');
        $case = $this->reviewedCase('returned_to_police', 'further_investigation');
        $review = DB::table('case_reviews')->where('case_id', $case->id);
        $review->update(['reason_for_closure_id' => $settled]);
        $id = $review->value('id');
        $save = fn (string $finding) => $this->actingAs($this->lawyer)->put(route('crime.CaseReview.update', $id), [
            'case_id' => $case->id, 'action_type' => 'review', 'evidence_status' => $finding,
            'review_date' => now()->toDateString(), 'reason_for_closure_id' => $settled, 'closure_decision' => 'nfa',
        ]);

        // A settled case cannot go back for investigation, including one saved earlier.
        $this->actingAs($this->lawyer)->get(route('crime.AgReview.create', $case->id))->assertRedirect(route('crime.CaseReview.edit', $id));
        $save('returned_to_police')->assertSessionHasErrors('reason_for_closure_id');
        $save('insufficient_evidence')->assertSessionHasNoErrors();

        $this->get(route('crime.AgReview.create', $case->id))->assertOk()->assertSee('Case resolved out of court');
        $this->submit($case, 'closure')->assertRedirect();
        $round = $this->latest($case);
        $this->actingAs($this->dpp)->get(route('crime.ag-reviews.show', $round->id))->assertOk()
            ->assertSee('Case resolved out of court (recommended closure: No Further Action)');
        $this->post(route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'forward']);
        $this->actingAs($this->ag)->get(route('crime.ag-reviews.edit', $round->id))->assertOk()->assertSee('Case resolved out of court');
    }

    public function test_closure_choice_is_kept_only_when_closing_the_file(): void
    {
        $reason = DB::table('reasons_for_closure')->where('reason_description', 'Lack of evidence')->value('id');
        foreach (['returned_to_police' => null, 'insufficient_evidence' => 'nolle_prosequi'] as $finding => $saved) {
            $case = $this->reviewedCase($finding);
            $review = DB::table('case_reviews')->where('case_id', $case->id);
            $review->delete();
            $this->actingAs($this->lawyer)->post(route('crime.CaseReview.store'), [
                'case_id' => $case->id, 'evidence_status' => $finding, 'review_date' => now()->toDateString(),
                'reason_for_closure_id' => $reason, 'closure_decision' => 'nolle_prosequi',
            ])->assertSessionHasNoErrors();
            $this->assertSame($saved, $review->value('closure_decision'));
        }

        // One saved before the fix no longer shows the contradiction.
        $old = new \App\Models\OAG\Crime\CaseReview([
            'evidence_status' => 'returned_to_police', 'closure_decision' => 'nolle_prosequi', 'reason_for_closure_id' => $reason,
        ]);
        $this->assertSame('Lack of evidence', $old->reasonSummary());
    }

    public function test_submit_page_asks_for_what_the_recommendation_needs(): void
    {
        foreach ([
            ['returned_to_police', 'further_investigation', 'What should the Police do?', false],
            ['insufficient_evidence', 'closure', 'Why should the file be closed?', false],
            ['sufficient_evidence', 'magistrates_police', 'Brief for the DPP and AG', true],
            ['sufficient_evidence', 'prosecute', 'Brief for the DPP and AG', true],
        ] as [$finding, $recommendation, $label, $charge]) {
            $case = $this->reviewedCase($finding, $recommendation);
            $page = $this->actingAs($this->lawyer)->get(route('crime.AgReview.create', $case->id))->assertOk()
                ->assertSee($label)->assertSee('name="brief_files[]"', false);
            $charge ? $page->assertSee('name="charge_files[]"', false) : $page->assertDontSee('name="charge_files[]"', false);
        }

        $case = $this->reviewedCase('returned_to_police', 'further_investigation');
        $this->submit($case, 'further_investigation', ['submission_notes' => ''])
            ->assertSessionHasErrors(['submission_notes' => 'Write what the Police should do.']);
    }

    public function test_case_reviews_page_shows_the_next_step(): void
    {
        $page = route('crime.CaseReview.index');
        $settled = DB::table('reasons_for_closure')->where('reason_description', 'Case resolved out of court')->value('id');
        $new = $this->reviewedCase('pending_review', 'prosecute');
        DB::table('case_reviews')->where('case_id', $new->id)->delete();
        $this->actingAs($this->lawyer)->get($page)->assertOk()->assertSee('Not started')->assertSee('Start review');

        $this->reviewedCase('pending_review', 'prosecute');
        $wrong = $this->reviewedCase('returned_to_police', 'further_investigation');
        DB::table('case_reviews')->where('case_id', $wrong->id)->update(['reason_for_closure_id' => $settled]);
        $ready = $this->reviewedCase('insufficient_evidence');
        $submit = route('crime.AgReview.create', $ready->id);
        $this->get($page)->assertOk()->assertSee('Continue review')->assertSee('Correct review')
            ->assertSee('This reason does not fit the finding.')->assertSee($submit, false);

        // With the DPP: nothing left for the lawyer to do on it.
        $this->submit($ready, 'closure')->assertRedirect();
        $this->get($page)->assertOk()->assertSee('With DPP')->assertSee('Waiting for the DPP')->assertSee('Waiting for ' . $this->lawyer->name)->assertDontSee($submit, false);

        // The DPP sees every review but not the lawyer's steps; another lawyer sees none.
        $this->actingAs($this->dpp)->get($page)->assertOk()->assertSee('Case resolved out of court')
            ->assertSee('Change lawyer')->assertDontSee('Correct review');
        $this->actingAs(\App\Models\User::factory()->create()->assignRole('user'))->get($page)->assertOk()->assertDontSee('Republic vs Procedure');

        // View opens the review report, also once the case is closed.
        $review = DB::table('case_reviews')->where('case_id', $ready->id)->value('id');
        $ready->update(['status' => 'closed']);
        $this->actingAs($this->lawyer)->followingRedirects()->get(route('crime.CaseReview.show', $review))->assertOk()
            ->assertSee('Case Review Report')->assertSee('Case closed.');
    }

    public function test_changing_the_lawyer_leaves_the_review_alone(): void
    {
        $case = $this->reviewedCase('insufficient_evidence');
        $this->submit($case, 'closure')->assertRedirect();
        $review = DB::table('case_reviews')->where('case_id', $case->id)->first();
        $new = \App\Models\User::factory()->create(['name' => 'Lawyer New'])->assignRole('user');
        $form = route('crime.criminalCase.showReallocationForm', $case->id);
        $save = route('crime.criminalCase.reallocate', $case->id);
        $today = now('Pacific/Tarawa');
        $data = ['to_lawyer_id' => $new->id, 'reallocation_reason' => 'On leave', 'reallocation_date' => $today->toDateString()];

        $this->actingAs($this->dpp)->get(route('crime.CaseReview.index'))->assertOk()->assertSee($form, false);
        $this->get($form)->assertOk()->assertSee('Lawyer New')->assertDontSee('evidence_status', false);
        $this->post($save, ['to_lawyer_id' => $this->lawyer->id] + $data)->assertSessionHasErrors('to_lawyer_id');
        $this->post($save, ['reallocation_date' => $today->copy()->addDay()->toDateString()] + $data)->assertSessionHasErrors('reallocation_date');
        $this->post($save, $data)->assertSessionHasNoErrors()->assertRedirect(route('crime.criminalCase.show', $case->id));
        $this->get(route('crime.criminalCase.show', $case->id))->assertOk()->assertSee('Waiting for Lawyer New to accept the case.');
        $this->get(route('crime.CaseReview.index'))->assertOk()->assertSee('With DPP')->assertSee('Waiting for Lawyer New to accept');
        $this->assertEquals($review, DB::table('case_reviews')->where('case_id', $case->id)->first());

        $list = $this->getJson(route('crime.criminalCase.datatables'))->assertOk();
        $this->assertSame(['With DPP', 'Waiting for Lawyer New to accept'], [$list->json('data.0.status_label'), $list->json('data.0.status_note')]);

        // The new lawyer finds it on the board, and accepts before touching the review.
        $edit = route('crime.CaseReview.edit', $review->id);
        $this->actingAs($new)->get(route('crime.boards.index'))->assertOk()->assertSee('Cases allocated to you to accept or reject');
        DB::table('ag_reviews')->where('case_id', $case->id)->delete();
        $this->get($edit)->assertForbidden();
        $this->post(route('crime.criminalCase.accept', $case->id))->assertRedirect();
        $this->get($edit)->assertOk()->assertDontSee('Action Type');

        // Rejected later on, it goes back to the DPP; a closed case keeps its lawyer.
        $case->fresh()->update(['status' => 'rejected']);
        $this->actingAs($this->dpp)->get(route('crime.CaseReview.index'))->assertOk()->assertSee('Waiting for the DPP to choose another lawyer');
        $case->fresh()->update(['status' => 'closed']);
        $this->get($form)->assertForbidden();
        $this->post($save, $data)->assertForbidden();
    }

    public function test_review_form_uses_tarawa_time(): void
    {
        $case = $this->reviewedCase('insufficient_evidence');
        DB::table('case_reviews')->where('case_id', $case->id)->delete();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-06 21:31', 'UTC'));
        $this->actingAs($this->lawyer)->get(route('crime.CaseReview.create', $case->id))->assertOk()->assertSee('value="2026-12-07T09:31"', false);
    }

    public function test_further_investigation_stays_open_until_the_police_send_the_file_back(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 03:00', 'UTC'));
        $today = fn () => now('Pacific/Tarawa')->toDateString();
        $approve = function (CriminalCase $case, string $recommendation) use ($today) {
            $this->submit($case, $recommendation, ['submitted_at' => $today()])->assertRedirect()->assertSessionHasNoErrors();
            $round = $this->latest($case);
            $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $round->id), ['action' => 'forward']);
            $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $round->id), ['ag_decision' => 'approved', 'decision_date' => $today()]);
            $this->assertSame('Approved — Return to Police', $this->label($case, $this->registrar));
        };
        $return = fn (CriminalCase $case) => $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $case->id, 'date_returned' => $today(),
        ])->assertRedirect(route('crime.police-returns.index'));

        $case = $this->reviewedCase('returned_to_police', 'further_investigation');
        $case->update(['date_of_allocation' => $today()]);
        DB::table('cases')->where('id', $case->id)->update(['accepted_at' => now()]);
        $reviewId = DB::table('case_reviews')->where('case_id', $case->id)->value('id');
        $approve($case, 'further_investigation');
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $case->id))->assertOk()->assertSee('The case stays open')
            ->assertSee('Brief for the DPP and AG.')->assertDontSee('Record return and close file');
        $return($case);
        $this->get(route('crime.police-returns.index'))->assertSee('Return to the Police recorded.');

        // Open, waiting, and nobody moves it on meanwhile.
        $this->assertSame('accepted', $case->fresh()->status);
        $this->assertNull($case->fresh()->closed_at);
        $this->assertSame('Waiting for Police', $this->label($case, $this->registrar));
        $this->get(route('crime.boards.index'))->assertSee('Files with the Police');
        $this->get(route('crime.PoliceReturn.create', $case->id))->assertForbidden();
        $this->actingAs($this->lawyer)->get(route('crime.CaseReview.edit', $reviewId))->assertForbidden();
        $this->get(route('crime.AgReview.create', $case->id))->assertForbidden();

        // Only the Registrar records the file coming back, once, with a sensible date.
        $record = PoliceReturn::where('case_id', $case->id)->firstOrFail();
        $back = route('crime.police-returns.receive-back', $record->id);
        foreach ([$this->lawyer, $this->dpp, $this->ag] as $user) {
            $this->actingAs($user)->post($back, ['received_back_at' => $today()])->assertForbidden();
        }

        // The officer's name can be added later by the Registrar, once.
        $officer = route('crime.police-returns.received-by', $record->id);
        $show = route('crime.police-returns.show', $record->id);
        $this->get($show)->assertOk()->assertDontSee($officer, false)->assertDontSee($back, false);
        $this->post($officer, ['received_by' => 'Sgt. Wrong'])->assertForbidden();
        $this->actingAs($this->registrar)->get($show)->assertOk()->assertSee($officer, false)->assertSee('Since today');
        $this->post($officer, ['received_by' => ''])->assertSessionHasErrors('received_by');
        $this->post($officer, ['received_by' => 'Sgt. Teaote'])->assertRedirect($show);
        $this->post($officer, ['received_by' => 'Sgt. Other'])->assertForbidden();
        $this->get($show)->assertOk()->assertSee('Sgt. Teaote')->assertDontSee($officer, false);

        $this->travel(30)->days();
        $this->actingAs($this->registrar)->get(route('crime.police-returns.show', $record->id))->assertOk()->assertSee('File is back from the Police')
            ->assertSee('30 days')->assertSee('Brief for the DPP and AG.');
        $this->post($back, ['received_back_at' => '2026-12-01'])->assertSessionHasErrors('received_back_at');
        $this->post($back, ['received_back_at' => $today(), 'received_back_notes' => 'New witness statement.'])->assertSessionHasNoErrors();
        $this->post($back, ['received_back_at' => $today()])->assertForbidden();
        $this->get(route('crime.police-returns.show', $record->id))->assertOk()->assertSee('New witness statement.');
        $this->get(route('crime.police-returns.index'))->assertOk()->assertSeeInOrder(['File came back</span>', '6 Jan 2027'], false);

        // The lawyer must review again before a new submission.
        $this->assertSame('Under Review', $this->label($case, $this->lawyer));
        $this->actingAs($this->lawyer)->get(route('crime.AgReview.create', $case->id))->assertForbidden();
        $this->get(route('crime.CaseReview.edit', $reviewId))->assertOk();
        $this->get(route('crime.ag-reviews.show', $this->latest($case)->id))->assertOk()->assertSee('sent the file back');
        $this->put(route('crime.CaseReview.update', $reviewId), [
            'case_id' => $case->id, 'action_type' => 'review', 'evidence_status' => 'insufficient_evidence',
            'review_date' => $today(), 'reason_for_closure_id' => DB::table('reasons_for_closure')->value('id'),
        ])->assertSessionHasNoErrors();
        $approve($case, 'closure');
        $return($case);
        $this->assertSame('closed', $case->fresh()->status);
        $this->assertSame('Returned to Police', $this->label($case, $this->registrar));

        // The history keeps the two rounds apart.
        $this->actingAs($this->dpp)->get(route('crime.caseTimeline', $case->id))->assertOk()->assertDontSee('Check date')
            ->assertSeeInOrder(['for further investigation', 'Back from Police', 'Finding: Close the file', 'recommending: Close the file']);
    }

    /** Files returned for investigation before they were kept open can still come back. */
    public function test_a_closed_further_investigation_file_reopens_when_it_comes_back(): void
    {
        $case = $this->reviewedCase('returned_to_police', 'further_investigation');
        $case->update(['status' => 'closed', 'closed_at' => now()]);
        $record = PoliceReturn::create(['case_id' => $case->id, 'reason' => 'further_investigation', 'date_returned' => now()->subMonth(),
            'returned_by' => $this->registrar->id, 'created_by' => $this->registrar->id]);
        $this->assertSame('Returned to Police', $this->label($case, $this->registrar));
        $this->get(route('crime.CaseReview.index'))->assertOk()->assertSee('Waiting for the Police');

        $this->actingAs($this->registrar)->post(route('crime.police-returns.receive-back', $record->id), ['received_back_at' => now()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame('accepted', $case->fresh()->status);
        $this->assertNull($case->fresh()->closed_at);
        $this->assertSame('Under Review', $this->label($case, $this->lawyer));
    }

    public function test_magistrates_court_file_goes_back_to_police_to_prosecute(): void
    {
        $case = $this->reviewedCase('sufficient_evidence', 'magistrates_police');

        $this->submit($case, 'magistrates_police')->assertRedirect();
        $review = $this->latest($case);
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $review->id), ['action' => 'forward']);
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $review->id), [
            'ag_decision' => 'approved', 'decision_date' => now()->toDateString(),
        ])->assertRedirect();

        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $case->id, 'date_returned' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame('magistrates_police', PoliceReturn::where('case_id', $case->id)->value('reason'));
    }

    /** A real upload whose content type is read from the bytes, like on the server. */
    private function realUpload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_word_files_read_as_generic_binary_are_accepted_but_other_files_are_not(): void
    {
        $case = $this->reviewedCase('sufficient_evidence');

        // Not a document at all: rejected, naming the file.
        $this->submit($case, 'prosecute', ['charge_files' => [$this->realUpload('notes.txt', 'plain text')]])
            ->assertSessionHasErrors(['charge_files.0' => 'notes.txt is not a PDF, Word document or image (pdf, doc, docx, jpg, png).']);

        // Called .pdf but the content is plain text: rejected.
        $this->submit($case, 'prosecute', ['charge_files' => [$this->realUpload('charge.pdf', 'not really a pdf')]])
            ->assertSessionHasErrors('charge_files.0');

        // A genuine .docx that the server can only read as binary data: accepted.
        $this->submit($case, 'prosecute', [
            'charge_files' => [$this->realUpload('charge.docx', str_repeat("\x9f\x03\x77\x00\xe1", 2048 / 4))],
            'brief_files' => [$this->realUpload('brief.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertCount(1, $this->latest($case)->documentsOf('charge'));
    }

    public function test_documents_can_be_previewed_and_commented_on_by_the_reviewers(): void
    {
        $case = $this->reviewedCase('sufficient_evidence');
        $this->submit($case, 'prosecute', [
            'charge_files' => [UploadedFile::fake()->create('charge.pdf', 10, 'application/pdf')],
            'brief_files' => [UploadedFile::fake()->create('old-brief.doc', 10, 'application/msword')],
        ])->assertRedirect();
        $round = $this->latest($case);
        $charge = $round->documentsOf('charge')->first();
        $doc = $round->documentsOf('brief')->first();
        $outsider = User::factory()->create()->assignRole('user');

        // Shown inside the page, not downloaded; old .doc files have no preview.
        $preview = $this->actingAs($this->dpp)->get(route('crime.ag-reviews.preview', [$round->id, $charge->id]));
        $preview->assertOk();
        $this->assertStringStartsWith('inline', $preview->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $preview->headers->get('Content-Type'));
        $this->actingAs($this->dpp)->get(route('crime.ag-reviews.preview', [$round->id, $doc->id]))->assertNotFound();
        $this->actingAs($outsider)->get(route('crime.ag-reviews.preview', [$round->id, $charge->id]))->assertForbidden();

        // The page lists the documents with the viewer.
        $this->actingAs($this->dpp)->get(route('crime.ag-reviews.show', $round->id))
            ->assertOk()->assertSee('docViewer', false)->assertSee('charge.pdf');

        // DPP and lawyer comment; both see the thread with role labels.
        $commentsUrl = route('crime.ag-reviews.document-comments', [$round->id, $charge->id]);
        $this->actingAs($this->dpp)->postJson($commentsUrl, ['body' => 'Count 1: add the date.'])
            ->assertCreated()->assertJsonPath('comment.role', 'DPP')->assertJsonPath('comment.mine', true);
        $this->actingAs($this->lawyer)->postJson($commentsUrl, ['body' => 'Done.'])->assertCreated();
        $this->actingAs($this->lawyer)->postJson($commentsUrl, ['body' => ''])->assertUnprocessable();
        $this->actingAs($outsider)->postJson($commentsUrl, ['body' => 'Hi'])->assertForbidden();

        $thread = $this->actingAs($this->ag)->getJson($commentsUrl)->assertOk()->json('comments');
        $this->assertSame(['Count 1: add the date.', 'Done.'], array_column($thread, 'body'));
        $this->assertSame(['DPP', 'Lawyer'], array_column($thread, 'role'));

        // Only the author can delete a comment.
        $dppComment = $thread[0]['id'];
        $this->actingAs($this->lawyer)->deleteJson($commentsUrl.'/'.$dppComment)->assertForbidden();
        $this->actingAs($this->dpp)->deleteJson($commentsUrl.'/'.$dppComment)->assertNoContent();
        $this->assertCount(1, $this->actingAs($this->ag)->getJson($commentsUrl)->json('comments'));
    }

    public function test_related_records_lists_each_stage_of_the_case(): void
    {
        // Midday in Tarawa, when the UTC and Tarawa dates are the same.
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 00:30', 'UTC'));
        $case = $this->reviewedCase('sufficient_evidence');
        $url = route('crime.relatedRecords', $case->id);

        // Nothing past the review yet: empty states, not empty tables.
        $this->actingAs($this->lawyer)->get($url)->assertOk()
            ->assertSee('Republic vs Procedure')
            ->assertSee('Not submitted to the DPP yet.')
            ->assertSee('No court case recorded yet.')
            ->assertDontSee('dataTables', false);

        $this->submit($case, 'prosecute', ['charge_files' => [UploadedFile::fake()->create('charge.pdf', 10, 'application/pdf')]]);
        $round = $this->latest($case);
        \App\Models\OAG\Crime\CourtCase::create([
            'case_id' => $case->id,
            'high_court_case_number' => 'HCCrC 12/2026',
            'charge_file_dated' => now(),
            'created_by' => $this->lawyer->id,
        ]);

        $this->actingAs($this->dpp)->get($url)->assertOk()
            ->assertSee('Submissions to the DPP / AG')
            ->assertSee($round->stageLabel())
            ->assertSee(route('crime.ag-reviews.show', $round->id), false)
            ->assertSee('HCCrC 12/2026')
            ->assertDontSee('Not submitted to the DPP yet.')
            ->assertSee('No appeal.');

        // The timeline leads with the events grouped by phase; the certified
        // record is still on the page for printing.
        $this->actingAs($this->dpp)->get(route('crime.caseTimeline', $case->id))->assertOk()
            ->assertSeeInOrder(['Case review', 'Case Reviewed', 'DPP and AG', 'Submitted to DPP', 'Court', 'Court Case Filed'])
            ->assertSee('Latest')
            ->assertSee('Certified Record of Case Proceedings')
            ->assertSee('Register of Proceedings')
            // The certification is pre-filled with who issued it and when.
            ->assertSee($this->dpp->name . ', Director of Public Prosecutions')
            ->assertSee(now('Pacific/Tarawa')->format('d F Y'))
            ->assertDontSee('Check date');

        // A judgment typed with a date years before the filing is flagged;
        // verdict and outcome read as words; court notices are on the record.
        \App\Models\OAG\Crime\CourtCase::where('case_id', $case->id)->update([
            'judgment_delivered_date' => '1990-02-12', 'verdict' => 'not_guilty', 'court_outcome' => 'lose',
        ]);
        \App\Models\OAG\Crime\CourtNotice::create([
            'case_id' => $case->id, 'notice_type' => 'PTC', 'notice_details' => 'PTC on 10 January',
            'received_at' => now(), 'received_by' => $this->registrar->id, 'created_by' => $this->registrar->id,
        ]);
        $this->actingAs($this->dpp)->get(route('crime.caseTimeline', $case->id))->assertOk()
            ->assertSee('Check date')
            ->assertSee('1 date is earlier than a step that came before it')
            ->assertSee('Verdict: Not guilty. Outcome: Lost.')
            ->assertSee('Court Notice Received')
            ->assertSee('PTC: PTC on 10 January.');
    }

    public function test_case_review_form_labels_its_recommendations(): void
    {
        $case = $this->reviewedCase('sufficient_evidence');
        DB::table('case_reviews')->where('case_id', $case->id)->delete();

        $page = $this->actingAs($this->lawyer)->get(route('crime.CaseReview.create', $case->id))->assertOk();
        // Each option is labelled in normal text, not white-on-white.
        foreach (AgReview::RECOMMENDATIONS as $value => $label) {
            $page->assertSee('for="rec_' . $value . '"', false)->assertSee($label);
        }
        $this->assertStringNotContainsString('form-check-label text-white', $page->getContent());
        $this->assertStringNotContainsString('for="closure_decision" class="text-white"', $page->getContent());
        $page->assertSee('Your finding on the evidence')->assertSee('Still reviewing')->assertSee('Counts to charge');

        // A count typed on a save that fails comes back, not blank.
        $this->actingAs($this->lawyer)->from(route('crime.CaseReview.create', $case->id))->followingRedirects()
            ->post(route('crime.CaseReview.store'), [
                'case_id' => $case->id, 'evidence_status' => 'sufficient_evidence', 'review_date' => now()->format('Y-m-d\TH:i'),
                'recommendation' => 'prosecute',
                'offences' => [['offence_name' => 'Assault occasioning harm', 'category_id' => '', 'statute_reference' => 'section 236 of the Penal Code']],
            ])
            ->assertSee('The review was not saved.')
            ->assertSee('value="Assault occasioning harm"', false)
            ->assertSee('value="section 236 of the Penal Code"', false);

        // The edit form keeps typed counts after a failed save too.
        $review = DB::table('case_reviews')->insertGetId([
            'case_id' => $case->id, 'evidence_status' => 'pending_review', 'review_date' => now(),
            'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->lawyer)->from(route('crime.CaseReview.edit', $review))->followingRedirects()
            ->put(route('crime.CaseReview.update', $review), [
                'case_id' => $case->id, 'evidence_status' => 'sufficient_evidence', 'review_date' => now()->format('Y-m-d\TH:i'),
                'offences' => [['offence_name' => 'Burglary', 'category_id' => '', 'particulars' => 'Entered the store at night']],
            ])
            ->assertSee('value="Burglary"', false)
            ->assertSee('Entered the store at night');
    }

    public function test_pages_render_for_each_role(): void
    {
        $case = $this->reviewedCase('sufficient_evidence');
        $this->actingAs($this->lawyer)->get(route('crime.AgReview.create', $case->id))->assertOk()->assertSee('Submit to DPP');
        $this->submit($case, 'prosecute', ['charge_files' => [UploadedFile::fake()->create('charge.pdf', 10, 'application/pdf')]]);
        $review = $this->latest($case);

        $this->actingAs($this->dpp)->get(route('crime.ag-reviews.show', $review->id))->assertOk()->assertSee('Forward to AG');
        $this->actingAs($this->lawyer)->get(route('crime.ag-reviews.show', $review->id))->assertOk()->assertDontSee('Forward to AG');
        $this->actingAs($this->dpp)->get(route('crime.ag-reviews.index'))->assertOk();
        $board = $this->actingAs($this->dpp)->get(route('crime.boards.index'))->assertOk()->assertSee('Submissions to review');
        // One way to each place: no Quick actions or stage chart repeating the
        // workflow strip; the extra lists live in a single "More" menu.
        $board->assertDontSee('Quick actions')->assertDontSee('Cases by stage')->assertSee('Reference lists');
        $board->assertSee('Open case list &amp; workflow actions', false);
        $this->assertSame(1, substr_count($board->getContent(), 'href="' . route('crime.accused.index') . '"'));

        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.dpp-decision', $review->id), ['action' => 'forward']);
        $this->actingAs($this->ag)->get(route('crime.ag-reviews.edit', $review->id))->assertOk()->assertSee('Sign the charge')->assertSee('sig-pad', false);
        $this->actingAs($this->ag)->get(route('crime.criminalCase.show', $case->id))->assertOk();
        $this->actingAs($this->registrar)->get(route('crime.police-returns.index'))->assertOk();
    }
}

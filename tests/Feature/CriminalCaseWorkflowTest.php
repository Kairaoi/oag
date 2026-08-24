<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CaseReview;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\OAG\Crime\OffenceCategory;
use App\Models\OAG\Crime\RegistryDispatch;
use App\Models\User;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Walks a single case through the entire crime-module pipeline — create,
 * allocate, accept, review, DPP finalize, submit to AG, AG approve, file in
 * Court, record the Court Case judgment — asserting the state each step is
 * actually supposed to produce. This is the "golden path" the whole crime
 * module is built around; most of the bugs found by hand this session
 * (broken routes, missing joins, wrong column names) would have been caught
 * immediately by a test walking through it like this.
 */
class CriminalCaseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $dpp;
    private User $lawyer;
    private User $ag;
    private User $lawClerk;
    private int $islandId;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        // Only the reference data this workflow actually touches (islands,
        // offence categories) plus roles/permissions — not the full
        // DatabaseSeeder, which also seeds unrelated civil-case/legal-task
        // modules that would only slow this down.
        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->lawClerk = User::factory()->create()->assignRole('law_clerk');

        $this->islandId = Island::query()->value('id');
        $this->categoryId = OffenceCategory::query()->value('id');
    }

    public function test_case_moves_from_creation_to_a_court_judgment(): void
    {
        // 1. Registrar creates the case.
        $this->actingAs($this->registrar)->post(route('crime.criminalCase.store'), [
            'case_file_number' => 'TEST-001',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Test Defendant',
            'island_id' => $this->islandId,
        ])->assertRedirect();

        $case = CriminalCase::where('case_file_number', 'TEST-001')->firstOrFail();
        $this->assertSame('pending', $case->status);

        // 2. DPP allocates it to the lawyer.
        $this->actingAs($this->dpp)->post(route('crime.criminalCase.allocateLawyer', $case->id), [
            'to_lawyer_id' => $this->lawyer->id,
            'reallocation_date' => now()->toDateString(),
        ])->assertRedirect();

        $case->refresh();
        $this->assertSame('allocated', $case->status);
        $this->assertSame($this->lawyer->id, $case->lawyer_id);

        // 3. Lawyer accepts it.
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.accept', $case->id))
            ->assertRedirect();

        $case->refresh();
        $this->assertSame('accepted', $case->status);

        // 4. Lawyer submits the brief & charge — sufficient evidence, one offence.
        $this->actingAs($this->lawyer)->post(route('crime.CaseReview.store'), [
            'case_id' => $case->id,
            'evidence_status' => 'sufficient_evidence',
            'review_date' => now()->toDateString(),
            'offence_particulars' => 'Test offence particulars.',
            'offences' => [
                ['offence_name' => 'Test Theft', 'category_id' => $this->categoryId, 'domestic_violence' => false],
            ],
        ])->assertRedirect();

        $review = CaseReview::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('sufficient_evidence', $review->evidence_status);
        $this->assertSame('pending', $review->dpp_status);
        $this->assertDatabaseHas('case_offence', [
            'case_id' => $case->id,
            'category_id' => $this->categoryId,
        ]);

        // 5. DPP finalizes the brief.
        $this->actingAs($this->dpp)->post(route('crime.CaseReview.dppFinalize', $review->id), [
            'decision' => 'finalized',
        ])->assertRedirect();

        $review->refresh();
        $this->assertSame('finalized', $review->dpp_status);

        // 6. DPP submits the finalized brief to the AG.
        $this->actingAs($this->dpp)->post(route('crime.ag-reviews.store'), [
            'case_id' => $case->id,
            'submitted_at' => now()->toDateString(),
        ])->assertRedirect();

        $agReview = AgReview::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('pending', $agReview->ag_decision);

        // 7. AG approves it.
        $this->actingAs($this->ag)->put(route('crime.ag-reviews.update', $agReview->id), [
            'ag_decision' => 'approved',
            'decision_date' => now()->toDateString(),
        ])->assertRedirect();

        $agReview->refresh();
        $this->assertSame('approved', $agReview->ag_decision);

        // 8. Law Clerk files the charge in Court.
        $this->actingAs($this->lawClerk)->post(route('crime.registry-dispatches.store'), [
            'case_id' => $case->id,
            'date_dispatched' => now()->toDateString(),
            'dispatched_to' => 'High Court',
        ])->assertRedirect();

        $this->assertTrue(RegistryDispatch::where('case_id', $case->id)->exists());

        // 9. Lawyer records the Court Case judgment.
        $this->actingAs($this->lawyer)->post(route('crime.court-cases.store'), [
            'case_id' => $case->id,
            'charge_file_dated' => now()->toDateString(),
            'court_outcome' => 'win',
            'judgment_delivered_date' => now()->toDateString(),
        ])->assertRedirect();

        $courtCase = CourtCase::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('win', $courtCase->court_outcome);

        // Won and judged, but not yet returned to Police — still "Judgment
        // Delivered", not "Completed".
        $listRow = collect(
            $this->actingAs($this->dpp)
                ->getJson(route('crime.criminalCase.datatables') . '?draw=1&start=0&length=50')
                ->json('data')
        )->firstWhere('id', $case->id);

        $this->assertNotNull($listRow, 'The completed case should appear in the case list.');
        $this->assertSame('Judgment Delivered', $listRow['case_status']);

        // 10. Law Clerk records the file's return to Police, closing the case.
        $this->actingAs($this->lawClerk)->post(route('crime.court-cases.returnToPolice', $courtCase->id))
            ->assertRedirect();

        $courtCase->refresh();
        $this->assertNotNull($courtCase->returned_to_police_at);
        $this->assertSame($this->lawClerk->id, $courtCase->returned_to_police_by);

        $listRow = collect(
            $this->actingAs($this->dpp)
                ->getJson(route('crime.criminalCase.datatables') . '?draw=1&start=0&length=50')
                ->json('data')
        )->firstWhere('id', $case->id);

        $this->assertSame('Completed', $listRow['case_status']);
    }

    public function test_only_the_law_clerk_can_return_a_won_case_to_police_and_only_once(): void
    {
        $case = CriminalCase::create([
            'case_file_number' => 'TEST-003',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Return To Police Test',
            'island_id' => $this->islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->registrar->id,
        ]);

        $courtCase = CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->toDateString(),
            'court_outcome' => 'win',
            'judgment_delivered_date' => now()->toDateString(),
            'created_by' => $this->lawyer->id,
        ]);

        // The lawyer who won the case isn't the Law Clerk and can't do this.
        $this->actingAs($this->lawyer)
            ->post(route('crime.court-cases.returnToPolice', $courtCase->id))
            ->assertForbidden();

        $this->actingAs($this->lawClerk)
            ->post(route('crime.court-cases.returnToPolice', $courtCase->id))
            ->assertRedirect();

        $courtCase->refresh();
        $this->assertNotNull($courtCase->returned_to_police_at);

        // Doing it again should 403 — already returned.
        $this->actingAs($this->lawClerk)
            ->post(route('crime.court-cases.returnToPolice', $courtCase->id))
            ->assertForbidden();
    }

    public function test_a_lawyer_without_the_registrar_role_cannot_create_a_case(): void
    {
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.store'), [
            'case_file_number' => 'TEST-002',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Should Not Be Created',
            'island_id' => $this->islandId,
        ])->assertForbidden();

        $this->assertDatabaseMissing('cases', ['case_file_number' => 'TEST-002']);
    }
}

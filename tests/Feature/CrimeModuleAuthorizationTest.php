<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CaseReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\OAG\Crime\OffenceCategory;
use App\Models\User;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression coverage for the crime-module IDOR/broken-access-control gaps
 * fixed in CriminalCaseController, CaseReviewController and AgReviewController:
 * the allocate/reallocate form pages had no permission check, CaseReview and
 * AgReview destroy() had none at all, and CaseReview edit/update let any
 * authenticated user view or rewrite a brief that wasn't assigned to them.
 */
class CrimeModuleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $dpp;
    private User $ag;
    private User $lawyer;
    private User $otherLawyer;
    private User $lawClerk;
    private User $superAdmin;
    private int $islandId;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->otherLawyer = User::factory()->create()->assignRole('user');
        $this->lawClerk = User::factory()->create()->assignRole('registrar');
        $this->superAdmin = User::factory()->create()->assignRole('super_admin');

        $this->islandId = Island::query()->value('id');
        $this->categoryId = OffenceCategory::query()->value('id');
    }

    private function makeAllocatedCase(): CriminalCase
    {
        return CriminalCase::create([
            'case_file_number' => 'AUTH-TEST-'.uniqid(),
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Authorization Test',
            'island_id' => $this->islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->registrar->id,
        ]);
    }

    public function test_only_dpp_and_super_admin_can_view_the_allocation_form(): void
    {
        $case = CriminalCase::create([
            'case_file_number' => 'AUTH-TEST-ALLOC',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Allocation Form Test',
            'island_id' => $this->islandId,
            'status' => 'pending',
            'created_by' => $this->registrar->id,
        ]);

        $this->actingAs($this->registrar)
            ->get(route('crime.criminalCase.allocateForm', $case->id))
            ->assertForbidden();

        $this->actingAs($this->lawyer)
            ->get(route('crime.criminalCase.allocateForm', $case->id))
            ->assertForbidden();

        $this->actingAs($this->dpp)
            ->get(route('crime.criminalCase.allocateForm', $case->id))
            ->assertOk();

        $this->actingAs($this->superAdmin)
            ->get(route('crime.criminalCase.allocateForm', $case->id))
            ->assertOk();
    }

    public function test_only_dpp_and_super_admin_can_view_the_reallocation_form(): void
    {
        $case = $this->makeAllocatedCase();

        $this->actingAs($this->lawClerk)
            ->get(route('crime.criminalCase.showReallocationForm', $case->id))
            ->assertForbidden();

        $this->actingAs($this->dpp)
            ->get(route('crime.criminalCase.showReallocationForm', $case->id))
            ->assertOk();
    }

    public function test_only_the_assigned_lawyer_can_edit_a_case_review(): void
    {
        $case = $this->makeAllocatedCase();

        $review = CaseReview::create([
            'case_id' => $case->id,
            'evidence_status' => 'sufficient_evidence',
            'review_date' => now()->toDateString(),
            'created_by' => $this->lawyer->id,
        ]);

        // A different lawyer, not assigned to this case, can't even open the edit form...
        $this->actingAs($this->otherLawyer)
            ->get(route('crime.CaseReview.edit', $review->id))
            ->assertForbidden();

        // ...nor submit changes to it directly.
        $this->actingAs($this->otherLawyer)
            ->put(route('crime.CaseReview.update', $review->id), [
                'case_id' => $case->id,
                'evidence_status' => 'sufficient_evidence',
                'review_date' => now()->toDateString(),
                'offences' => [
                    ['offence_name' => 'Tampered Offence', 'category_id' => $this->categoryId, 'domestic_violence' => false],
                ],
            ])->assertForbidden();

        $this->assertDatabaseMissing('offences', ['offence_name' => 'Tampered Offence']);

        // The assigned lawyer can.
        $this->actingAs($this->lawyer)
            ->get(route('crime.CaseReview.edit', $review->id))
            ->assertOk();

        // Nobody else: the DPP changes the lawyer on a page of its own.
        foreach ([$this->dpp, $this->superAdmin] as $user) {
            $this->actingAs($user)->get(route('crime.CaseReview.edit', $review->id))->assertForbidden();
        }
        $this->actingAs($this->dpp)->put(route('crime.CaseReview.update', $review->id), [
            'case_id' => $case->id, 'action_type' => 'reallocate', 'new_lawyer_id' => $this->otherLawyer->id, 'reallocation_reason' => 'x',
            'evidence_status' => 'pending_review', 'review_date' => now()->toDateString(),
        ])->assertForbidden();
        $this->assertSame('sufficient_evidence', $review->fresh()->evidence_status);
    }

    public function test_only_super_admin_can_delete_a_case_review(): void
    {
        $case = $this->makeAllocatedCase();

        $review = CaseReview::create([
            'case_id' => $case->id,
            'evidence_status' => 'sufficient_evidence',
            'review_date' => now()->toDateString(),
            'created_by' => $this->lawyer->id,
        ]);

        $this->actingAs($this->dpp)
            ->delete(route('crime.CaseReview.destroy', $review->id))
            ->assertForbidden();

        $this->assertDatabaseHas('case_reviews', ['id' => $review->id]);

        $this->actingAs($this->superAdmin)
            ->delete(route('crime.CaseReview.destroy', $review->id));

        $this->assertSoftDeleted('case_reviews', ['id' => $review->id]);
    }

    public function test_only_super_admin_can_delete_an_ag_review(): void
    {
        $case = $this->makeAllocatedCase();

        $agReview = AgReview::create([
            'case_id' => $case->id,
            'submitted_by' => $this->dpp->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => 'pending',
            'created_by' => $this->dpp->id,
        ]);

        $this->actingAs($this->ag)
            ->delete(route('crime.ag-reviews.destroy', $agReview->id))
            ->assertForbidden();

        $this->assertDatabaseHas('ag_reviews', ['id' => $agReview->id]);

        $this->actingAs($this->superAdmin)
            ->delete(route('crime.ag-reviews.destroy', $agReview->id));

        $this->assertSoftDeleted('ag_reviews', ['id' => $agReview->id]);
    }
}

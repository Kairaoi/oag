<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * AG review records: the AG records a decision once; only the DPP (HOD)
 * may withdraw an undecided submission; decided reviews are permanent.
 * Rows here are inserted without a status, like pre-DPP data, so this also
 * covers reading the stage from ag_decision.
 */
class AgReviewPermissionsTest extends TestCase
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
            'lawyer' => User::factory()->create()->assignRole('user'),
            'ag' => User::factory()->create()->assignRole('ag'),
            'registrar' => User::factory()->create()->assignRole('registrar'),
            'allocator' => User::factory()->create()->givePermissionTo(['Allocate:Case', 'Reallocate:Case']),
        ];

        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $this->case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Test',
            'date_file_received' => now()->subMonth(),
            'island_id' => $islandId,
            'lawyer_id' => $this->users['lawyer']->id,
            'status' => 'accepted',
            'created_by' => $this->users['hod']->id,
        ]);
    }

    private function makeReview(string $decision = 'pending'): AgReview
    {
        $id = DB::table('ag_reviews')->insertGetId([
            'case_id' => $this->case->id,
            'submitted_by' => $this->users['lawyer']->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => $decision,
            'decision_date' => $decision === 'pending' ? null : now()->toDateString(),
            'created_by' => $this->users['lawyer']->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return AgReview::findOrFail($id);
    }

    public function test_ag_records_a_decision_on_a_pending_review(): void
    {
        $review = $this->makeReview();

        $this->actingAs($this->users['ag'])->get(route('crime.ag-reviews.edit', $review->id))->assertOk();
        $this->actingAs($this->users['ag'])->put(route('crime.ag-reviews.update', $review->id), [
            'ag_decision' => 'approved',
            'decision_date' => now()->toDateString(),
            'ag_signature' => self::SIGNATURE,
        ])->assertRedirect(route('crime.ag-reviews.index'));

        $this->assertSame('approved', $review->fresh()->ag_decision);
        $this->assertSame('approved', $review->fresh()->status);
        $this->assertNotNull($review->fresh()->charge_signed_at);
    }

    public function test_a_recorded_decision_cannot_be_changed(): void
    {
        $review = $this->makeReview('approved');

        $this->actingAs($this->users['ag'])->get(route('crime.ag-reviews.edit', $review->id))->assertForbidden();
        $this->actingAs($this->users['ag'])->put(route('crime.ag-reviews.update', $review->id), [
            'ag_decision' => 'rejected',
            'decision_date' => now()->toDateString(),
        ])->assertForbidden();

        $this->assertSame('approved', $review->fresh()->ag_decision);
    }

    public function test_only_the_hod_can_withdraw_a_pending_submission(): void
    {
        $review = $this->makeReview();

        foreach (['ag', 'lawyer', 'registrar', 'allocator'] as $who) {
            $this->actingAs($this->users[$who])->delete(route('crime.ag-reviews.destroy', $review->id))
                ->assertForbidden();
        }
        $this->assertNotNull(AgReview::find($review->id));

        $this->actingAs($this->users['hod'])->delete(route('crime.ag-reviews.destroy', $review->id))
            ->assertRedirect(route('crime.ag-reviews.index'));
        $this->assertNull(AgReview::find($review->id));
    }

    public function test_decided_reviews_can_never_be_deleted(): void
    {
        foreach (['approved', 'rejected'] as $decision) {
            $review = $this->makeReview($decision);
            $this->actingAs($this->users['hod'])->delete(route('crime.ag-reviews.destroy', $review->id))
                ->assertForbidden();
            $this->assertNotNull(AgReview::find($review->id));
        }
    }

    public function test_submission_page_is_for_the_criminal_division_and_its_own_lawyers(): void
    {
        $url = route('crime.ag-reviews.show', $this->makeReview()->id);
        $newLawyer = User::factory()->create()->assignRole('user');

        foreach ([User::factory()->create(), User::factory()->create()->assignRole('staff'), $newLawyer] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
        foreach ($this->users as $user) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        // Moved to another lawyer: they can read it, and so can the one who submitted it.
        $this->case->update(['lawyer_id' => $newLawyer->id]);
        $this->actingAs($newLawyer)->get($url)->assertOk();
        $this->actingAs($this->users['lawyer'])->get($url)->assertOk();
    }

    public function test_show_page_offers_record_decision_only_to_the_ag_while_pending(): void
    {
        $review = $this->makeReview();
        $edit = route('crime.ag-reviews.edit', $review->id);

        $this->actingAs($this->users['ag'])->get(route('crime.ag-reviews.show', $review->id))
            ->assertOk()->assertSee($edit, false)->assertSee('Record Decision');
        $this->actingAs($this->users['lawyer'])->get(route('crime.ag-reviews.show', $review->id))
            ->assertOk()->assertDontSee($edit, false);

        $review->update(['ag_decision' => 'approved', 'decision_date' => now()->toDateString()]);
        $this->actingAs($this->users['ag'])->get(route('crime.ag-reviews.show', $review->id))
            ->assertOk()->assertDontSee($edit, false);
    }
}

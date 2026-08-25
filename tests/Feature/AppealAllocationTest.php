<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\User;
use App\Notifications\CourtCaseAppealed;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Covers the two OAG-procedure fixes for the judgment-appeal branch (clause
 * 15.3): the AG can allocate a won-and-appealed case's appeal directly (not
 * just DPP), and the AG gets notified the moment the appeal is flagged —
 * digitizing "the law clerk will bring up the appeal to the AG".
 */
class AppealAllocationTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $dpp;
    private User $ag;
    private User $lawyer;
    private int $islandId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->lawyer = User::factory()->create()->assignRole('user');

        $this->islandId = Island::query()->value('id');
    }

    private function makeWonJudgedCase(): array
    {
        $case = CriminalCase::create([
            'case_file_number' => 'APPEAL-TEST-'.uniqid(),
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Appeal Allocation Test',
            'island_id' => $this->islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->registrar->id,
            'allocated_by' => $this->dpp->id,
            'allocated_at' => now(),
        ]);

        $agReview = AgReview::create([
            'case_id' => $case->id,
            'submitted_by' => $this->dpp->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => 'approved',
            'decision_date' => now()->toDateString(),
            'created_by' => $this->dpp->id,
            'updated_by' => $this->ag->id,
        ]);

        $courtCase = CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->toDateString(),
            'court_outcome' => 'win',
            'judgment_delivered_date' => now()->toDateString(),
            'created_by' => $this->lawyer->id,
        ]);

        return [$case, $agReview, $courtCase];
    }

    public function test_flagging_a_won_case_as_appealed_notifies_the_ag_and_dpp(): void
    {
        Notification::fake();

        [$case, , $courtCase] = $this->makeWonJudgedCase();

        $response = $this->actingAs($this->lawyer)
            ->put(route('crime.court-cases.update', $courtCase->id), [
                'case_id' => $case->id,
                'charge_file_dated' => $courtCase->charge_file_dated,
                'court_outcome' => 'win',
                'judgment_delivered_date' => $courtCase->judgment_delivered_date,
                'is_appealed' => '1',
            ]);
        $errors = $response->getSession()->get('errors')?->getMessages() ?? [];
        $this->assertSame([], $errors, json_encode($errors));
        $response->assertRedirect();

        Notification::assertSentTo($this->ag, CourtCaseAppealed::class);
        Notification::assertSentTo($this->dpp, CourtCaseAppealed::class);

        // Flipping it a second time (already true) must not re-notify.
        Notification::fake();

        $this->actingAs($this->lawyer)
            ->put(route('crime.court-cases.update', $courtCase->id), [
                'case_id' => $case->id,
                'charge_file_dated' => $courtCase->charge_file_dated,
                'court_outcome' => 'win',
                'judgment_delivered_date' => $courtCase->judgment_delivered_date,
                'is_appealed' => '1',
            ])
            ->assertRedirect();

        Notification::assertNothingSent();
    }

    public function test_ag_can_allocate_the_appeal_directly_but_a_plain_lawyer_cannot(): void
    {
        [$case, , $courtCase] = $this->makeWonJudgedCase();
        $courtCase->update(['is_appealed' => true]);

        $otherLawyer = User::factory()->create()->assignRole('user');

        // A plain lawyer (not DPP or AG) still cannot allocate an appeal.
        $this->actingAs($this->lawyer)
            ->get(route('crime.appeal.create', $case->id))
            ->assertForbidden();

        // The AG can — and the form defaults "Allocate To" to the original case lawyer.
        $response = $this->actingAs($this->ag)->get(route('crime.appeal.create', $case->id));
        $response->assertOk();
        $response->assertSee(
            '<option value="'.$this->lawyer->id.'" selected>'.$this->lawyer->name.'</option>',
            false
        );

        $this->actingAs($this->ag)->post(route('crime.appeal.store'), [
            'case_id' => $case->id,
            'allocated_to' => $otherLawyer->id,
            'appeal_case_number' => 'APP-001',
            'filing_date_type' => 'court',
            'filing_date_value' => now()->toDateString(),
            'court_outcome' => 'win',
            'judgment_delivered_date' => $courtCase->judgment_delivered_date,
            'appeal_status' => 'pending',
        ])->assertRedirect();

        $this->assertDatabaseHas('appeal_details', [
            'case_id' => $case->id,
            'allocated_to' => $otherLawyer->id,
            'appeal_case_number' => 'APP-001',
        ]);
    }
}

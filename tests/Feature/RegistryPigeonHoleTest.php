<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtNotice;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\OAG\Crime\RegistryDispatch;
use App\Models\User;
use App\Notifications\CourtNoticeGivenToLawyer;
use App\Notifications\SignedChargeCopyGivenToLawyer;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Covers the two "physical handoff" loops the Registry runs, per the OAG
 * procedure: the signed charge copy coming back from Court and being given
 * to the lawyer (RegistryDispatch), and a court notice (PTC, etc.) arriving
 * via the pigeon hole — driver to Registry to lawyer (CourtNotice).
 */
class RegistryPigeonHoleTest extends TestCase
{
    use RefreshDatabase;

    private User $lawClerk;
    private User $lawyer;
    private CriminalCase $case;
    private RegistryDispatch $dispatch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->lawClerk = User::factory()->create()->assignRole('registrar');
        $this->lawyer = User::factory()->create()->assignRole('user');

        $islandId = Island::query()->value('id');

        $this->case = CriminalCase::create([
            'case_file_number' => 'PIGEON-TEST-001',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Pigeon Hole Test',
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->lawClerk->id,
        ]);

        $this->dispatch = RegistryDispatch::create([
            'case_id' => $this->case->id,
            'date_dispatched' => now()->toDateString(),
            'dispatched_to' => 'High Court',
            'dispatched_by' => $this->lawClerk->id,
            'created_by' => $this->lawClerk->id,
        ]);
    }

    public function test_law_clerk_records_the_signed_charge_copy_returning_to_the_lawyer(): void
    {
        Notification::fake();

        $this->assertNull($this->dispatch->copy_returned_at);

        $this->actingAs($this->lawClerk)
            ->post(route('crime.registry-dispatches.copyReceived', $this->dispatch->id))
            ->assertRedirect();

        $this->dispatch->refresh();
        $this->assertNotNull($this->dispatch->copy_returned_at);
        $this->assertNotNull($this->dispatch->given_to_lawyer_at);

        Notification::assertSentTo($this->lawyer, SignedChargeCopyGivenToLawyer::class);

        // Doing it again should 403 — already recorded.
        $this->actingAs($this->lawClerk)
            ->post(route('crime.registry-dispatches.copyReceived', $this->dispatch->id))
            ->assertForbidden();
    }

    public function test_a_plain_lawyer_cannot_record_the_copy_return(): void
    {
        $this->actingAs($this->lawyer)
            ->post(route('crime.registry-dispatches.copyReceived', $this->dispatch->id))
            ->assertForbidden();

        $this->dispatch->refresh();
        $this->assertNull($this->dispatch->copy_returned_at);
    }

    public function test_law_clerk_logs_a_court_notice_and_hands_it_to_the_lawyer(): void
    {
        Notification::fake();

        // Log the notice (driver delivered it to Registry).
        $this->actingAs($this->lawClerk)
            ->post(route('crime.court-notices.store'), [
                'case_id' => $this->case->id,
                'notice_type' => 'PTC',
                'hearing_date' => '2026-09-12',
                'notice_details' => 'PTC set for 12 September 2026, 9:00am.',
                'received_at' => now()->toDateTimeString(),
            ])
            ->assertRedirect();

        $notice = CourtNotice::where('case_id', $this->case->id)->firstOrFail();
        $this->assertSame($this->lawClerk->id, $notice->received_by);
        $this->assertNull($notice->given_to_lawyer_at);

        // The notice page: what it is, whether it reached the lawyer, and the
        // Registry's next step; the lawyer sees it but not the button.
        $this->actingAs($this->lawClerk)->get(route('crime.court-notices.show', $notice->id))->assertOk()
            ->assertSee('PTC (Pre-Trial Conference)')
            ->assertSee('PTC set for 12 September 2026, 9:00am.')
            ->assertSee('Not yet given to ' . $this->lawyer->name)
            ->assertSee(route('crime.court-notices.givenToLawyer', $notice->id), false);
        $this->actingAs($this->lawyer)->get(route('crime.court-notices.show', $notice->id))->assertOk()
            ->assertDontSee(route('crime.court-notices.givenToLawyer', $notice->id), false);
        $otherLawyer = User::factory()->create()->assignRole('user');
        $this->actingAs($otherLawyer)->get(route('crime.court-notices.show', $notice->id))->assertForbidden();

        // Hand it to the lawyer.
        $this->actingAs($this->lawClerk)
            ->post(route('crime.court-notices.givenToLawyer', $notice->id))
            ->assertRedirect();

        $notice->refresh();
        $this->assertNotNull($notice->given_to_lawyer_at);
        $this->assertSame($this->lawClerk->id, $notice->given_to_lawyer_by);

        Notification::assertSentTo($this->lawyer, CourtNoticeGivenToLawyer::class);
        $this->actingAs($this->lawClerk)->get(route('crime.court-notices.show', $notice->id))->assertOk()
            ->assertSee('Given to ' . $this->lawyer->name)
            ->assertDontSee(route('crime.court-notices.givenToLawyer', $notice->id), false);

        // Doing it again should 403 — already handed over.
        $this->actingAs($this->lawClerk)
            ->post(route('crime.court-notices.givenToLawyer', $notice->id))
            ->assertForbidden();
    }

    public function test_a_court_notice_cannot_be_logged_before_the_case_is_filed_in_court(): void
    {
        $unfiledCase = CriminalCase::create([
            'case_file_number' => 'PIGEON-TEST-002',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Unfiled Test',
            'island_id' => Island::query()->value('id'),
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->lawClerk->id,
        ]);

        $this->actingAs($this->lawClerk)
            ->get(route('crime.court-notices.create', $unfiledCase->id))
            ->assertForbidden();

        $this->actingAs($this->lawClerk)
            ->post(route('crime.court-notices.store'), [
                'case_id' => $unfiledCase->id,
                'notice_type' => 'PTC',
                'received_at' => now()->toDateTimeString(),
            ])
            ->assertForbidden();
    }
}

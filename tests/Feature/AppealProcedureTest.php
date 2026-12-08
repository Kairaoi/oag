<?php

namespace Tests\Feature;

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
 * Criminal Prosecution Division procedure, steps 13-16 (after judgment):
 * won case returned to the Police, judgment copies recorded, appeal by the
 * accused registered and allocated by the AG or DPP.
 */
class AppealProcedureTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $otherLawyer;
    private User $dpp;
    private User $ag;
    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->otherLawyer = User::factory()->create()->assignRole('user');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->registrar = User::factory()->create()->assignRole('registrar');
    }

    /** An AG-approved, dispatched case with a judged court case. */
    private function judgedCase(string $verdict = 'guilty'): array
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Judgment',
            'date_file_received' => now()->subYear(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->registrar->id,
        ]);
        DB::table('ag_reviews')->insert([
            'case_id' => $case->id, 'submitted_by' => $this->lawyer->id, 'submitted_at' => now()->subMonths(8)->toDateString(),
            'ag_decision' => 'approved', 'status' => 'approved', 'recommendation' => 'prosecute',
            'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $courtCase = CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->subMonths(6),
            'judgment_delivered_date' => now()->subWeek(),
            'verdict' => $verdict,
            'created_by' => $this->lawyer->id,
        ]);

        return [$case, $courtCase];
    }

    private function row(CriminalCase $case, User $as): object
    {
        $this->actingAs($as);
        return app(CriminalCaseRepository::class)->getForDataTable('')->firstWhere('id', $case->id);
    }

    // --- 15(1) Won case: file returned to the Police ---------------------

    public function test_won_case_file_is_returned_to_the_police_and_closed(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');
        $this->assertTrue($this->row($case, $this->registrar)->can_return_after_judgment);

        $this->actingAs($this->lawyer)->get(route('crime.PoliceReturn.create', $case->id))->assertForbidden();
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $case->id))->assertOk()->assertSee('The case was won');
        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $case->id, 'date_returned' => now()->toDateString(),
        ])->assertRedirect();

        $return = PoliceReturn::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('judgment_won', $return->reason);
        $this->assertSame($courtCase->id, (int) $return->court_case_id);
        $this->assertSame('closed', $case->fresh()->status);
        $this->assertSame('Returned to Police', $this->row($case, $this->registrar)->case_status);
        // No appeal, and the AG still hears how it ended.
        $this->assertSame(1, $this->ag->notifications()->where('data', 'like', '%the case is closed. Final result for the OAG: won%')->count());
    }

    public function test_the_ag_and_dpp_are_told_the_trial_result(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');
        $judged = $courtCase->judgment_delivered_date->toDateString();
        $courtCase->update(['judgment_delivered_date' => null, 'verdict' => null]);
        $save = fn (?string $verdict) => $this->actingAs($this->lawyer)->put(route('crime.court-cases.update', $courtCase->id), [
            'charge_file_dated' => $courtCase->charge_file_dated->toDateString(), 'judgment_delivered_date' => $verdict ? $judged : null, 'verdict' => $verdict,
        ])->assertSessionHasNoErrors();
        $told = fn () => [$this->ag->notifications()->count(), $this->dpp->notifications()->count(), $this->registrar->notifications()->count()];
        $last = fn () => $this->ag->notifications()->get()->pluck('data.message')->implode(' ');

        $save(null);
        $this->assertSame([0, 0, 0], $told());
        $save('not_guilty');
        $save('not_guilty'); // saved again: told once
        $this->assertSame([1, 1, 0], $told());
        $this->assertStringContainsString('Verdict: Not guilty. Result for the OAG: lost. The AG decides whether to appeal', $last());
        $save('guilty');
        $this->assertSame([2, 2, 0], $told());
        $this->assertStringContainsString('The verdict was changed to: Guilty. Result for the OAG: won', $last());
    }

    public function test_lost_case_or_running_appeal_is_not_returned(): void
    {
        [$lost] = $this->judgedCase('not_guilty');
        $this->assertFalse($this->row($lost, $this->registrar)->can_return_after_judgment);
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $lost->id))->assertForbidden();

        [$won, $courtCase] = $this->judgedCase('guilty');
        AppealNotice::create([
            'case_id' => $won->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'with_ag', 'registered_by' => $this->registrar->id,
        ]);
        $this->assertFalse($this->row($won, $this->registrar)->can_return_after_judgment);
        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $won->id, 'date_returned' => now()->toDateString(),
        ])->assertForbidden();
        // ...and the DPP can't close it either while the appeal is unhandled.
        $this->assertFalse($this->row($won, $this->dpp)->can_close);
    }

    // --- 15(2) Judgment copies ---------------------------------------------

    public function test_registrar_records_judgment_copies_once(): void
    {
        [$case, $courtCase] = $this->judgedCase();
        $url = route('crime.court-cases.judgment-copies', $courtCase->id);

        $this->actingAs($this->registrar)->get(route('crime.court-cases.show', $courtCase->id))
            ->assertOk()->assertSee('Record judgment copies');
        $this->actingAs($this->lawyer)->post($url, ['judgment_copies_distributed_at' => now()->toDateString()])->assertForbidden();

        $this->actingAs($this->registrar)->post($url, ['judgment_copies_distributed_at' => now()->toDateString()])
            ->assertRedirect(route('crime.court-cases.show', $courtCase->id));
        $this->assertNotNull($courtCase->fresh()->judgment_copies_distributed_at);
        $this->assertSame($this->registrar->id, (int) $courtCase->fresh()->judgment_copies_recorded_by);

        $this->actingAs($this->registrar)->post($url, ['judgment_copies_distributed_at' => now()->toDateString()])->assertForbidden();
        $this->actingAs($this->ag)->get(route('crime.court-cases.show', $courtCase->id))->assertOk()->assertSee('Copies given to the AG');
    }

    // --- 15(3) Appeal by the accused -----------------------------------------

    public function test_the_accused_can_only_appeal_a_judgment_against_them(): void
    {
        // Convicted: the form offers the judgment with a readable verdict.
        [$convicted, $court] = $this->judgedCase('guilty');
        $this->actingAs($this->registrar)->get(route('crime.AppealNotice.create', $convicted->id))->assertOk()
            ->assertSee('Verdict: Guilty')
            ->assertSee('What happens next')
            ->assertDontSee('linear-gradient', false);
        $this->assertEquals(1, $this->row($convicted, $this->registrar)->appealable_by_accused_count);

        // Acquitted: nothing for the accused to appeal, and the list does not offer it.
        [$acquitted, $acquittal] = $this->judgedCase('not_guilty');
        $this->assertEquals(0, $this->row($acquitted, $this->registrar)->appealable_by_accused_count);
        // Back to the case with a plain explanation, not an error page.
        $this->actingAs($this->registrar)->get(route('crime.AppealNotice.create', $acquitted->id))
            ->assertRedirect(route('crime.criminalCase.show', $acquitted->id))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'nothing for the accused to appeal') && str_contains($m, 'the AG advises it'));
        $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
            'case_id' => $acquitted->id, 'court_case_id' => $acquittal->id, 'received_date' => now()->toDateString(),
        ])->assertRedirect(route('crime.criminalCase.show', $acquitted->id));
        $this->assertSame(0, AppealNotice::where('case_id', $acquitted->id)->count());
        $this->followingRedirects()->actingAs($this->registrar)->get(route('crime.AppealNotice.create', $acquitted->id))
            ->assertOk()->assertSee('There is nothing for the accused to appeal');
    }

    public function test_ag_allocates_an_appeal_by_the_accused_directly(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');

        // A defence appeal can't be recorded until the appeal is allocated.
        $appeal = [
            'case_id' => $case->id, 'appeal_case_number' => 'CA-' . uniqid(), 'filing_date_type' => 'defendant',
            'filing_date_value' => now()->toDateString(), 'appeal_status' => 'pending',
        ];
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $appeal)->assertSessionHasErrors('filing_date_type');

        // Law clerk records it; only the Registrar can.
        $this->actingAs($this->lawyer)->get(route('crime.AppealNotice.create', $case->id))->assertForbidden();
        $this->actingAs($this->registrar)->get(route('crime.AppealNotice.create', $case->id))->assertOk();
        $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
        ])->assertRedirect();
        $notice = AppealNotice::where('case_id', $case->id)->firstOrFail();
        $this->assertSame('with_ag', $notice->status);
        $this->assertSame('Appeal Lodged by Accused', $this->row($case, $this->ag)->case_status);
        // Only one open at a time.
        $this->actingAs($this->registrar)->get(route('crime.AppealNotice.create', $case->id))
            ->assertRedirect(route('crime.criminalCase.show', $case->id))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'already being handled'));

        // The DPP can't allocate it while it is with the AG.
        $this->actingAs($this->dpp)->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->otherLawyer->id])->assertForbidden();

        // AG allocates directly to a different lawyer -> case moves to them.
        $this->actingAs($this->ag)->get(route('crime.appeal-notices.show', $notice->id))->assertOk()->assertSee('Send to the DPP');
        $this->actingAs($this->ag)->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->otherLawyer->id])->assertRedirect();
        $notice->refresh();
        $this->assertSame('allocated', $notice->status);
        $this->assertSame($this->ag->id, (int) $notice->ag_id);
        $this->assertSame($this->otherLawyer->id, (int) $case->fresh()->lawyer_id);
        $this->assertDatabaseHas('case_reallocations', ['case_id' => $case->id, 'from_lawyer_id' => $this->lawyer->id, 'to_lawyer_id' => $this->otherLawyer->id]);
        $this->assertSame('Appeal Allocated', $this->row($case, $this->otherLawyer)->case_status);

        // The form shows who can be recorded as appealing: the accused is
        // ready (allocated), the Republic is not (no AG advice).
        $courtCase->update(['high_court_case_number' => 'HCCrC 9/2026']);
        $this->actingAs($this->otherLawyer)->get(route('crime.appeal.create', $case->id))->assertOk()
            ->assertSee('Who is appealing?')
            ->assertSee('Ready: the appeal was recorded by the Registry and allocated to you.')
            ->assertSee('Not yet: the AG must advise an appeal')
            ->assertSee('value="HCCrC 9/2026"', false)
            ->assertDontSee('linear-gradient', false);

        // Now the allocated lawyer can record the defence appeal - without an
        // outcome, which is not known when the appeal is first recorded.
        $this->post(route('crime.appeal.store'), $appeal + ['court_outcome' => 'win'])->assertSessionHasErrors('judgment_delivered_date');
        $this->actingAs($this->otherLawyer)->post(route('crime.appeal.store'), $appeal)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeal_details', ['case_id' => $case->id, 'court_outcome' => null, 'filing_date_source' => 'defendant']);
    }

    public function test_ag_can_send_the_appeal_to_the_dpp_for_allocation(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');
        $notice = AppealNotice::create([
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'with_ag', 'registered_by' => $this->registrar->id,
        ]);

        $this->actingAs($this->dpp)->post(route('crime.appeal-notices.send-to-dpp', $notice->id))->assertForbidden();
        // It waits on the submissions page for whoever has it.
        $waits = fn (User $u) => str_contains($this->actingAs($u)->get(route('crime.ag-reviews.index'))->assertOk()->getContent(), route('crime.appeal-notices.show', $notice->id) . '" class="btn btn-primary');
        $this->assertSame([true, false, false], [$waits($this->ag), $waits($this->dpp), $waits($this->lawyer)]);
        $this->actingAs($this->ag)->post(route('crime.appeal-notices.send-to-dpp', $notice->id), ['ag_comments' => 'Please allocate.'])->assertRedirect();
        $this->assertSame('with_dpp', $notice->fresh()->status);
        $this->assertSame([false, true], [$waits($this->ag), $waits($this->dpp)]);

        $this->actingAs($this->ag)->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->lawyer->id])->assertForbidden();
        $this->actingAs($this->dpp)->get(route('crime.boards.index'))->assertOk()->assertSee('Appeals by the accused to allocate');
        $this->actingAs($this->dpp)->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->lawyer->id])->assertRedirect();

        $notice->refresh();
        $this->assertSame('allocated', $notice->status);
        $this->assertSame($this->dpp->id, (int) $notice->allocated_by);
        $this->assertSame('Please allocate.', $notice->ag_comments); // kept from the AG step
        // Same lawyer: no reallocation recorded.
        $this->assertDatabaseMissing('case_reallocations', ['case_id' => $case->id]);
    }

    public function test_registrar_can_cancel_an_appeal_recorded_by_mistake(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');
        $record = function () use ($case, $courtCase) {
            $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
                'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(), 'notes' => 'Against sentence.',
            ])->assertSessionHasNoErrors();

            return AppealNotice::where('case_id', $case->id)->sole();
        };
        $notice = $record();
        $cancel = route('crime.appeal-notices.cancel', $notice->id);
        $show = route('crime.appeal-notices.show', $notice->id);

        foreach ([$this->lawyer, $this->dpp, $this->ag] as $user) {
            $this->actingAs($user)->get($show)->assertOk()->assertDontSee($cancel, false);
            $this->post($cancel, ['cancel_reason' => 'x'])->assertForbidden();
        }
        $this->actingAs($this->registrar)->get($show)->assertOk()->assertSee($cancel, false)
            ->assertSee('Who acts next')->assertSee('The Registry has nothing more to do for now.');
        $this->post($cancel)->assertSessionHasErrors('cancel_reason');
        $this->post($cancel, ['cancel_reason' => 'Wrong case.'])->assertRedirect(route('crime.appeal-notices.index'));

        // The case is as it was; the entry is kept, and the AG is told.
        $this->assertSoftDeleted('appeal_notices', ['id' => $notice->id]);
        $this->assertSame('Judgment — Won', $this->row($case, $this->registrar)->case_status);
        $this->get(route('crime.PoliceReturn.create', $case->id))->assertOk();
        $this->assertSame(1, $this->ag->notifications()->where('type', \App\Notifications\AppealNoticeCancelled::class)->count());
        $this->assertSame(0, $this->dpp->notifications()->count());
        $this->actingAs($this->ag)->get($show)->assertOk()->assertSee('Cancelled: recorded by mistake')
            ->assertSee('Against sentence.')->assertSee('Wrong case.')->assertDontSee('Send to the DPP');
        $this->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->lawyer->id])->assertNotFound();

        // With the DPP it can still be cancelled, and the DPP is told too.
        $second = $record();
        $second->update(['status' => 'with_dpp']);
        $this->post(route('crime.appeal-notices.cancel', $second->id), ['cancel_reason' => 'Again.'])->assertSessionHas('success');
        $this->assertSame(1, $this->dpp->notifications()->count());

        // Once a lawyer has it, it stays.
        $third = $record();
        $third->update(['status' => 'allocated', 'allocated_lawyer_id' => $this->lawyer->id]);
        $this->post(route('crime.appeal-notices.cancel', $third->id), ['cancel_reason' => 'Too late.'])->assertSessionHas('error');
        $this->assertNotSoftDeleted('appeal_notices', ['id' => $third->id]);
    }

    public function test_a_case_the_accused_wins_on_appeal_is_not_returned_as_won(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');
        $today = now()->toDateString();
        AppealNotice::create([
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => $today, 'status' => 'allocated',
            'registered_by' => $this->registrar->id, 'allocated_lawyer_id' => $this->lawyer->id,
        ]);
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), [
            'case_id' => $case->id, 'appeal_case_number' => 'CA-' . uniqid(), 'filing_date_type' => 'defendant',
            'filing_date_value' => $today, 'appeal_status' => 'pending',
        ])->assertSessionHasNoErrors();
        $id = DB::table('appeal_details')->where('case_id', $case->id)->value('id');
        $update = fn (array $data) => $this->actingAs($this->lawyer)->put(route('crime.appeal.update', $id), $data + ['appeal_status' => 'pending']);
        $notice = route('crime.appeal-notices.show', AppealNotice::where('case_id', $case->id)->value('id'));
        $this->get($notice)->assertOk()->assertSee('records the result on it');
        $returnable = function (bool $expected) use ($case) {
            $this->assertSame($expected, $this->row($case, $this->registrar)->can_return_after_judgment);
            $this->get(route('crime.PoliceReturn.create', $case->id))->assertStatus($expected ? 200 : 403);
        };

        // Only the lawyer on the case updates it, and only the DPP deletes it.
        $this->actingAs($this->otherLawyer)->get(route('crime.appeal.edit', $id))->assertForbidden();
        $this->put(route('crime.appeal.update', $id), ['appeal_status' => 'dismissed'])->assertForbidden();
        $this->delete(route('crime.appeal.destroy', $id))->assertForbidden();
        $this->actingAs($this->lawyer)->get(route('crime.appeal.edit', $id))->assertOk()->assertSee("The accused's appeal failed (OAG won)");
        $this->get(route('crime.appeal.index'))->assertOk()->assertSee('const canDelete = false', false);

        // The date and the result go together.
        $update(['judgment_delivered_date' => $today])->assertSessionHasErrors('court_outcome');
        $update(['court_outcome' => 'lose'])->assertSessionHasErrors('judgment_delivered_date');
        $update(['court_outcome' => 'lose', 'judgment_delivered_date' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('judgment_delivered_date');

        // The accused wins: not a won case; the DPP closes it.
        $update(['court_outcome' => 'lose', 'judgment_delivered_date' => $today])->assertSessionHasNoErrors();
        $this->get($notice)->assertOk()->assertSee('The result of the appeal is recorded.');
        $returnable(false);
        $this->assertTrue($this->row($case, $this->dpp)->can_close);
        $this->get(route('crime.boards.index', ['outcome' => 'lost']))->assertOk()->assertSee('Republic vs Judgment');
        $this->get(route('crime.boards.index', ['outcome' => 'won']))->assertOk()->assertDontSee('Republic vs Judgment');

        // The OAG wins, or the accused's appeal is dismissed: still won.
        $update(['court_outcome' => 'win', 'judgment_delivered_date' => $today])->assertSessionHasNoErrors();
        $returnable(true);
        $update(['appeal_status' => 'dismissed', 'court_outcome' => 'lose'])->assertSessionHasNoErrors();
        $this->assertSame('win', DB::table('appeal_details')->where('id', $id)->value('court_outcome'));
        $returnable(true);

        // Taken higher: unknown until the Court of Appeal decides, which then counts.
        $update(['appeal_status' => 'appealed'])->assertSessionHasNoErrors();
        $returnable(false);
        $higher = \App\Models\OAG\Crime\CourtOfAppeal::create([
            'case_id' => $case->id, 'appeal_filing_date' => $today, 'filing_date_source' => 'defendant',
            'judgment_delivered_date' => $today, 'court_outcome' => 'lose', 'created_by' => $this->lawyer->id, 'updated_by' => $this->lawyer->id,
        ]);
        $returnable(false);
        $higher->update(['court_outcome' => 'win']);
        $returnable(true);
    }

    public function test_the_dpp_and_lawyer_are_told_when_an_appeal_reaches_them(): void
    {
        $told = fn (User $user) => $user->notifications()->where('type', \App\Notifications\AppealNeedsAction::class)->count();

        [$won, $courtCase] = $this->judgedCase('guilty');
        $notice = AppealNotice::create([
            'case_id' => $won->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'with_ag', 'registered_by' => $this->registrar->id,
        ]);
        $this->actingAs($this->ag)->post(route('crime.appeal-notices.send-to-dpp', $notice->id));
        $this->assertSame([1, 0], [$told($this->dpp), $told($this->otherLawyer)]);
        $this->actingAs($this->dpp)->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->otherLawyer->id]);
        $this->assertSame([1, 1], [$told($this->dpp), $told($this->otherLawyer)]);

        [, $lost] = $this->judgedCase('not_guilty');
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $lost->id), ['grounds' => ['Misdirection']]);
        $this->assertSame([2, 0], [$told($this->dpp), $told($this->lawyer)]);
        $assessment = \App\Models\OAG\Crime\AppealAssessment::where('court_case_id', $lost->id)->sole();
        $this->actingAs($this->dpp)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id));
        $this->assertSame([2, 1], [$told($this->dpp), $told($this->lawyer)]);
    }

    public function test_court_of_appeal_needs_grounds_or_an_allocated_appeal(): void
    {
        [$case, $courtCase] = $this->judgedCase('not_guilty');

        // Lost case: the menu offers "Assess Grounds for Appeal" from the latest judgment.
        $row = $this->row($case, $this->lawyer);
        $this->assertSame('not_guilty', $row->latest_verdict);
        $this->assertSame($courtCase->id, (int) $row->latest_judged_court_case_id);
        $this->assertNull($row->latest_assessment_id);
        $this->assertSame(0, (int) $row->confirmed_grounds_count);

        // No confirmed grounds and no allocated appeal -> blocked.
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), ['case_id' => $case->id])->assertForbidden();

        // An allocated appeal by the accused clears it (then ordinary validation applies).
        AppealNotice::create([
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'allocated', 'registered_by' => $this->registrar->id, 'allocated_lawyer_id' => $this->lawyer->id,
            'allocated_by' => $this->ag->id, 'allocated_at' => now(),
        ]);
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), ['case_id' => $case->id])->assertStatus(302);
    }

    public function test_an_appeal_is_lodged_in_the_court_above_the_one_that_gave_judgment(): void
    {
        [$case, $courtCase] = $this->judgedCase('guilty');
        $this->assertNull($this->row($case, $this->lawyer)->lodge_appeal_in);
        $notice = AppealNotice::create([
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'allocated', 'registered_by' => $this->registrar->id, 'allocated_lawyer_id' => $this->lawyer->id,
            'allocated_by' => $this->ag->id, 'allocated_at' => now(),
        ]);
        $highCourtForm = fn () => $this->actingAs($this->lawyer)->get(route('crime.appeal.create', $case->id))->assertOk();

        $courtCase->update(['magistrate_court_case_number' => 'MC 1']);
        $this->assertSame('high_court', $this->row($case, $this->lawyer)->lodge_appeal_in);
        $highCourtForm()->assertDontSee('Open the Court of Appeal form');
        $courtCase->update(['high_court_case_number' => 'HC 1']);
        $row = $this->row($case, $this->lawyer);
        $this->assertSame('court_of_appeal', $row->lodge_appeal_in);
        $this->assertTrue($row->lodge_for_accused);
        $this->assertSame($row->lawyer_name, \App\Support\CrimeWorkflow::waitingFor($row));
        $this->assertFalse($row->can_take_further);
        $highCourtForm()->assertSee('Open the Court of Appeal form');

        // The result is recorded later, not when the appeal is lodged.
        $this->get(route('crime.courtOfAppeal.create', $case->id))->assertOk()->assertDontSee('name="court_outcome"', false);

        // Recording it in the Court of Appeal settles the accused's notice.
        $data = ['case_id' => $case->id, 'appeal_filing_date' => now('Pacific/Tarawa')->toDateString()];
        $this->post(route('crime.courtOfAppeal.store'), $data + ['filing_date_source' => 'court'])->assertSessionHasErrors('filing_date_source');
        $this->post(route('crime.courtOfAppeal.store'), $data + ['filing_date_source' => 'defendant'])->assertSessionHasNoErrors();
        $row = $this->row($case, $this->lawyer);
        $this->assertSame('Court of Appeal', $row->case_status);
        $this->assertSame('the court', \App\Support\CrimeWorkflow::waitingFor($row));
        $this->assertNull($row->lodge_appeal_in);
        $this->assertEquals(0, $row->open_appeal_notice_count);
        $this->get(route('crime.appeal-notices.index'))->assertOk()->assertSee('Handle the appeal in court');

        $higher = \App\Models\OAG\Crime\CourtOfAppeal::sole();
        $this->assertSame($higher->id, (int) $row->open_court_of_appeal_id);
        $this->get(route('crime.criminalCase.show', $case->id))->assertOk()->assertSee('Record the appeal result');
        $edit = route('crime.courtOfAppeal.update', $higher->id);
        $this->get(route('crime.courtOfAppeal.edit', $higher->id))->assertOk()->assertSee("The accused's appeal failed (OAG won)")->assertDontSee('Date from Court');
        $result = $data + ['filing_date_source' => 'defendant', 'court_outcome' => 'win'];
        $this->put($edit, $result)->assertSessionHasErrors('judgment_delivered_date');
        $this->actingAs($this->otherLawyer)->put($edit, $result)->assertForbidden();

        // The AG, DPP and Registrar are told once, when the result is recorded.
        $told = fn (User $u) => $u->notifications()->where('data', 'like', '%Result for the OAG: won%')->count();
        $result['judgment_delivered_date'] = $data['appeal_filing_date'];
        foreach ([$this->lawyer, $this->dpp] as $user) {
            $this->actingAs($user)->put($edit, $result)->assertSessionHasNoErrors()->assertRedirect(route('crime.courtOfAppeal.show', $higher->id));
            $this->assertSame([1, 1, 1], [$told($this->ag), $told($this->dpp), $told($this->registrar)]);
        }
        $row = $this->row($case, $this->lawyer);
        $this->assertFalse($row->can_take_further);
        $this->assertNull($row->lodge_appeal_in);
        $this->assertTrue($row->can_close);
        $this->assertSame('the Registrar', \App\Support\CrimeWorkflow::waitingFor($row));
        $this->get(route('crime.appeal-notices.show', $notice->id))->assertOk()->assertSee('The result of the appeal is recorded.');
        $this->actingAs($this->dpp)->get(route('crime.criminalCase.close', $case->id))->assertOk()->assertDontSee("can't be closed yet", false);

        // The AG sees where the case is now, and is told when it is closed.
        $now = fn () => $this->actingAs($this->ag)->getJson(route('crime.ag-reviews.datatables'))->assertOk()->json('data.0.case_now');
        $closed = fn () => $this->ag->notifications()->where('data', 'like', '%closed%Final result for the OAG: won%')->count();
        $this->assertSame('Appeal Decided', $now());
        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), ['case_id' => $case->id, 'date_returned' => $data['appeal_filing_date']])->assertSessionHasNoErrors();
        $this->assertSame(1, $closed());
        $this->assertSame('Returned to Police', $now());
        $case->fresh()->update(['status' => 'accepted', 'closed_at' => null]);
        $this->actingAs($this->dpp)->post(route('crime.criminalCase.close.store', $case->id), ['closed_at' => $data['appeal_filing_date'], 'closure_notes' => 'Done.'])->assertSessionHasNoErrors();
        $this->assertSame(2, $closed());

        $this->assertSame('Returned to Police', $now());

        // Case reviews: how a closed case ended, whether or not its file went back to the Police.
        \DB::table('case_reviews')->updateOrInsert(['case_id' => $case->id], ['evidence_status' => 'sufficient_evidence', 'review_date' => now(), 'created_by' => $this->lawyer->id]);
        $this->get(route('crime.CaseReview.index'))->assertOk()->assertSee('Returned to Police')->assertSee('The case was won')->assertDontSee('Waiting for');
        \App\Models\OAG\Crime\PoliceReturn::where('case_id', $case->id)->delete();
        $this->get(route('crime.CaseReview.index'))->assertOk()->assertSee('Closed: won');
        $this->get(route('crime.criminalCase.show', $case->id))->assertOk()->assertSee('Closed: won')->assertSee('The OAG won the case')
            ->assertSeeInOrder(['Trial', 'Guilty', 'Court of Appeal', "The accused's appeal failed", now('Pacific/Tarawa')->format('j M Y')]);
        $this->assertSame('Closed: won', $now());
        $this->assertSame('Closed: won', $this->getJson(route('crime.criminalCase.datatables'))->assertOk()->json('data.0.status_label'));
    }

    public function test_won_and_lost_cases_are_labelled_and_filterable(): void
    {
        [$won] = $this->judgedCase('guilty');
        [$lost] = $this->judgedCase('not_guilty');
        $won->update(['case_name' => 'Republic vs Winner']);
        $lost->update(['case_name' => 'Republic vs Loser']);

        $this->assertSame('Judgment — Won', $this->row($won, $this->dpp)->case_status);
        $this->assertSame('Judgment — Lost', $this->row($lost, $this->dpp)->case_status);

        $this->actingAs($this->dpp)->get(route('crime.boards.index', ['outcome' => 'won']))
            ->assertOk()->assertSee('Won cases')->assertSee('Republic vs Winner')->assertDontSee('Republic vs Loser');
        $this->actingAs($this->dpp)->get(route('crime.boards.index', ['outcome' => 'lost']))
            ->assertOk()->assertSee('Republic vs Loser')->assertDontSee('Republic vs Winner');

        // A won case stays in the list after its file is returned to the Police.
        $this->actingAs($this->registrar)->post(route('crime.police-returns.store'), [
            'case_id' => $won->id, 'date_returned' => now()->toDateString(),
        ]);
        $this->actingAs($this->dpp)->get(route('crime.boards.index', ['outcome' => 'won']))->assertSee('Republic vs Winner');
    }

    // --- 16 Lost case: the AG advises an appeal, the DPP passes it on ------

    public function test_ag_advises_an_appeal_and_the_dpp_passes_it_to_the_lawyer(): void
    {
        [$case, $courtCase] = $this->judgedCase('not_guilty');
        $advise = route('crime.appeal-assessments.advise', $courtCase->id);
        $store = route('crime.appeal-assessments.advise.store', $courtCase->id);

        // Only the AG advises.
        $this->actingAs($this->lawyer)->get($advise)->assertForbidden();
        $this->actingAs($this->dpp)->post($store, ['grounds' => ['x']])->assertForbidden();
        $this->actingAs($this->ag)->get(route('crime.court-cases.show', $courtCase->id))->assertOk()->assertSee('Decide on an appeal');
        $this->actingAs($this->ag)->get($advise)->assertOk();

        $this->actingAs($this->ag)->post($store, ['grounds' => ['', ' ']])->assertSessionHasErrors('grounds');
        $this->actingAs($this->ag)->post($store, [
            'grounds' => ['The judge misdirected on identification.', 'Fresh evidence.'],
            'ag_comments' => 'Lodge within time.',
        ])->assertRedirect();

        $assessment = \App\Models\OAG\Crime\AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->assertSame('advised_by_ag', $assessment->status);
        $this->assertTrue($assessment->isAgAdvice());
        $this->assertSame(2, $assessment->grounds()->count());
        $this->assertSame($this->lawyer->id, (int) $assessment->lawyer_id);
        $this->assertSame('advised_by_ag', $this->row($case, $this->dpp)->latest_assessment_status);

        // While with the DPP the lawyer can't file the Republic's appeal yet,
        // and the case can't be closed.
        $appeal = [
            'case_id' => $case->id, 'appeal_case_number' => 'RA-' . uniqid(), 'filing_date_type' => 'court',
            'filing_date_value' => now()->toDateString(), 'appeal_status' => 'pending',
        ];
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $appeal)->assertSessionHasErrors('filing_date_type');
        $this->assertFalse($this->row($case, $this->dpp)->can_close);

        // 16(2): the DPP passes the file to the assigned lawyer.
        $this->actingAs($this->lawyer)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id))->assertForbidden();
        $this->actingAs($this->dpp)->get(route('crime.appeal-assessments.show', $assessment->id))->assertOk()->assertSee('Pass to lawyer');
        $this->actingAs($this->dpp)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id))->assertRedirect();
        $this->assertSame('confirmed', $assessment->fresh()->status);

        // Now the lawyer lodges the appeal.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), $appeal)->assertSessionDoesntHaveErrors('filing_date_type');
        $this->assertDatabaseHas('appeal_details', ['case_id' => $case->id, 'filing_date_source' => 'court']);
    }

    public function test_ag_cannot_advise_on_a_won_case_or_twice(): void
    {
        [, $won] = $this->judgedCase('guilty');
        $this->actingAs($this->ag)->get(route('crime.appeal-assessments.advise', $won->id))->assertForbidden();

        [, $lost] = $this->judgedCase('dismissed');
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $lost->id), ['grounds' => ['One']])->assertRedirect();
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $lost->id), ['grounds' => ['Two']])->assertForbidden();
    }

    public function test_case_page_shows_who_acts_next_on_a_lost_case(): void
    {
        [$case, $courtCase] = $this->judgedCase('not_guilty');
        $page = fn (User $u) => $this->actingAs($u)->get(route('crime.criminalCase.show', $case->id))->assertOk();

        // Lost, nothing advised yet: with the AG, who gets "Decide on an appeal".
        $page($this->ag)->assertSee('with the AG')->assertSee(route('crime.appeal-assessments.advise', $courtCase->id), false);
        $page($this->lawyer)->assertSee('with the AG')->assertDontSee('Decide on an appeal');

        // AG advised: with the DPP, who gets "Pass to lawyer".
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $courtCase->id), ['grounds' => ['Misdirection']]);
        $page($this->dpp)->assertSee('with the DPP')->assertSee('Pass to lawyer');

        // Passed on: with the lawyer, who gets "Lodge the appeal".
        $assessment = \App\Models\OAG\Crime\AppealAssessment::where('court_case_id', $courtCase->id)->first();
        $this->actingAs($this->dpp)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id));
        $page($this->lawyer)->assertSee('with the Lawyer')->assertSee('Lodge the appeal');
    }

    public function test_appeal_and_return_lists_are_for_the_criminal_division(): void
    {
        [$case, $courtCase] = $this->judgedCase();
        $case->update(['case_name' => 'Republic vs Listed']);
        $today = now('Pacific/Tarawa')->toDateString();
        $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => $today,
        ])->assertSessionHasNoErrors();
        $notice = AppealNotice::firstOrFail();
        $return = PoliceReturn::create([
            'case_id' => $case->id, 'reason' => 'further_investigation', 'date_returned' => $today,
            'returned_by' => $this->registrar->id, 'created_by' => $this->registrar->id,
        ]);
        $lists = [route('crime.appeal-notices.index'), route('crime.police-returns.index')];
        $pages = [route('crime.appeal-notices.show', $notice->id), route('crime.police-returns.show', $return->id)];

        foreach ([User::factory()->create(), User::factory()->create()->assignRole('staff')] as $outsider) {
            foreach ([...$lists, ...$pages] as $url) {
                $this->actingAs($outsider)->get($url)->assertForbidden();
            }
        }
        $deputy = User::factory()->create()->assignRole('user')->givePermissionTo('Allocate:Case');
        foreach ([$this->registrar, $this->dpp, $this->ag, $this->lawyer, $deputy] as $user) {
            foreach ($lists as $url) {
                $this->actingAs($user)->get($url)->assertOk()->assertSee('Republic vs Listed');
            }
            foreach ($pages as $url) {
                $this->get($url)->assertOk();
            }
        }
        foreach ($lists as $url) {
            $this->actingAs($this->otherLawyer)->get($url)->assertOk()->assertDontSee('Republic vs Listed');
        }
        foreach ($pages as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_appeal_list_shows_who_acts_next_and_for_how_long(): void
    {
        [$case, $courtCase] = $this->judgedCase();
        $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
            'case_id' => $case->id, 'court_case_id' => $courtCase->id, 'received_date' => now('Pacific/Tarawa')->toDateString(),
        ]);
        $notice = AppealNotice::firstOrFail();
        $list = fn (User $user) => $this->actingAs($user)->get(route('crime.appeal-notices.index'))->assertOk();

        $list($this->registrar)->assertSee('Since today')->assertDontSee('Waiting on you');
        $this->travel(3)->days();
        $list($this->ag)->assertSee('Waiting on you')->assertSeeInOrder(['Allocate it, or send it to the DPP', '3 days']);

        // The count starts again for whoever it goes to.
        $this->post(route('crime.appeal-notices.send-to-dpp', $notice->id));
        $list($this->ag)->assertDontSee('Waiting on you');
        $this->travel(1)->days();
        $list($this->dpp)->assertSee('Waiting on you')->assertSeeInOrder(['Allocate it to a lawyer', '1 day']);

        $this->post(route('crime.appeal-notices.allocate', $notice->id), ['allocated_lawyer_id' => $this->otherLawyer->id]);
        $this->travel(2)->days();
        $list($this->otherLawyer)->assertSee('Waiting on you')->assertSeeInOrder(['Record the appeal', '2 days']);

        $appeal = \App\Models\OAG\Crime\AppealDetail::forceCreate([
            'case_id' => $case->id, 'appeal_case_number' => 'A1', 'appeal_filing_date' => now()->toDateString(),
            'filing_date_source' => 'defendant', 'appeal_status' => 'pending', 'created_by' => $this->otherLawyer->id,
        ]);
        $list($this->otherLawyer)->assertSee('Handle the appeal in court')->assertDontSee('Waiting on you');
        $appeal->forceFill(['judgment_delivered_date' => now()->toDateString()])->save();
        $list($this->registrar)->assertSee('Appeal decided');
    }

    public function test_appeal_pages_render(): void
    {
        [$case] = $this->judgedCase();
        $this->actingAs($this->ag)->get(route('crime.appeal-notices.index'))->assertOk();
        $this->actingAs($this->registrar)->get(route('crime.boards.index'))->assertOk()->assertSee('Won cases to return to the Police');
        $this->actingAs($this->registrar)->get(route('crime.criminalCase.show', $case->id))->assertOk();
    }
}

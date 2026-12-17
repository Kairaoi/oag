<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Case closure, appeal-needs-judgment, and registration role rules.
 */
class CriminalCaseLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $hod;
    private User $ag;
    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->hod = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->registrar = User::factory()->create()->assignRole('registrar');
    }

    private function makeCase(): CriminalCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);

        return CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Test',
            'date_file_received' => now()->subYear(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->hod->id,
        ]);
    }

    private function addCourtCase(CriminalCase $case, bool $judged): CourtCase
    {
        return CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->subMonths(6),
            'judgment_delivered_date' => $judged ? now()->subWeek() : null,
            'verdict' => 'guilty',
            'created_by' => $this->lawyer->id,
        ]);
    }

    private function approveByAg(CriminalCase $case): void
    {
        DB::table('ag_reviews')->insert([
            'case_id' => $case->id,
            'submitted_by' => $this->lawyer->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => 'approved',
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function datatableRow(CriminalCase $case, User $as)
    {
        $this->actingAs($as);

        return app(CriminalCaseRepository::class)->getForDataTable()->firstWhere('id', $case->id);
    }

    // --- Closing a finished matter -------------------------------------

    public function test_hod_can_close_a_finished_matter(): void
    {
        $case = $this->makeCase();
        $this->addCourtCase($case, judged: true);

        $this->assertTrue($this->datatableRow($case, $this->hod)->can_close);

        $this->actingAs($this->hod)->get(route('crime.criminalCase.close', $case->id))
            ->assertOk()->assertSee('Reason / final outcome');

        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(),
            'closure_notes' => 'Convicted and sentenced; no appeal lodged.',
        ])->assertRedirect(route('crime.criminalCase.index'));

        $case->refresh();
        $this->assertSame('closed', $case->status);
        $this->assertSame($this->hod->id, (int) $case->closed_by);
        $this->assertSame('Closed', $this->datatableRow($case, $this->hod)->case_status);
    }

    public function test_case_cannot_be_closed_while_something_is_still_running(): void
    {
        // No judgment yet.
        $case = $this->makeCase();
        $this->addCourtCase($case, judged: false);
        $this->assertFalse($this->datatableRow($case, $this->hod)->can_close);
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertSessionHasErrors('case');
        $this->assertSame('accepted', $case->fresh()->status);

        // Judgment in, but an appeal advised by the AG is still with the DPP.
        $case2 = $this->makeCase();
        $court = $this->addCourtCase($case2, judged: true);
        AppealAssessment::create([
            'case_id' => $case2->id, 'court_case_id' => $court->id, 'lawyer_id' => $this->lawyer->id,
            'has_grounds' => true, 'status' => AppealAssessment::STATUS_ADVISED, 'ag_decision' => 'advised',
        ]);
        $this->assertFalse($this->datatableRow($case2, $this->hod)->can_close);
        $this->actingAs($this->hod)->get(route('crime.criminalCase.close', $case2->id))
            ->assertOk()->assertSee('still with the DPP');
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case2->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertSessionHasErrors('case');

        // Judgment in, but an appeal is still pending.
        $case3 = $this->makeCase();
        $this->addCourtCase($case3, judged: true);
        DB::table('appeal_details')->insert([
            'case_id' => $case3->id, 'appeal_case_number' => 'APP-' . uniqid(), 'filing_date_source' => 'defendant', 'appeal_status' => 'pending',
            'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertFalse($this->datatableRow($case3, $this->hod)->can_close);
    }

    public function test_only_the_hod_can_close_a_case(): void
    {
        $case = $this->makeCase();
        $this->addCourtCase($case, judged: true);

        $this->actingAs($this->lawyer)->get(route('crime.criminalCase.close', $case->id))->assertForbidden();
        $this->actingAs($this->lawyer)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertForbidden();
        $this->assertSame('accepted', $case->fresh()->status);
    }

    public function test_lost_case_without_appeal_advice_is_closed_by_the_dpp(): void
    {
        // Procedure 16: if the AG advises no appeal, the matter is finished and
        // the DPP closes it; while an AG advice is with the DPP it stays open.
        $case = $this->makeCase();
        $court = $this->addCourtCase($case, judged: true);
        $court->update(['verdict' => 'not_guilty']);
        $row = $this->datatableRow($case, $this->hod);
        $this->assertTrue($row->can_close);
        $this->assertTrue($row->awaiting_ag_appeal);
        $this->get(route('home'))->assertOk()->assertDontSee('Finished matters ready to close');

        // The DPP confirms that the AG decided not to appeal.
        $other = $this->makeCase();
        $this->addCourtCase($other, judged: true)->update(['verdict' => 'dismissed']);
        $close = route('crime.criminalCase.close.store', $other->id);
        $data = ['closed_at' => now()->toDateString(), 'closure_notes' => 'Dismissed.'];
        $this->get(route('crime.criminalCase.close', $other->id))->assertOk()->assertSee('The AG has decided not to appeal');
        $this->post($close, $data)->assertSessionHasErrors('no_appeal');
        $this->assertSame('accepted', $other->fresh()->status);
        $this->post($close, $data + ['no_appeal' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('closed', $other->fresh()->status);
        $this->assertStringContainsString('the AG decided not to appeal', $other->fresh()->closure_notes);

        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $court->id), ['grounds' => ['Misdirection']]);
        $this->assertFalse($this->datatableRow($case, $this->hod)->can_close);
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $case->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'x',
        ])->assertSessionHasErrors();
        $this->assertNotSame('closed', $case->fresh()->status);
    }

    public function test_ag_decides_not_to_appeal_and_the_dpp_closes(): void
    {
        $case = $this->makeCase();
        $court = $this->addCourtCase($case, judged: true);
        $court->update(['verdict' => 'not_guilty']);
        $decide = route('crime.appeal-assessments.advise.store', $court->id);
        $form = route('crime.appeal-assessments.advise', $court->id);
        $submissions = route('crime.ag-reviews.index');

        // The lost case waits for the AG on the submissions page, and for nobody else.
        $this->actingAs($this->hod)->get($submissions)->assertOk()->assertDontSee($form, false);
        $this->post($decide, ['decision' => 'no_appeal', 'no_appeal_reason' => 'x'])->assertForbidden();
        $this->actingAs($this->ag)->get($submissions)->assertOk()->assertSee($form, false)->assertSee('Last day to appeal')->assertDontSee('All clear');
        $this->get($form)->assertOk()->assertSee('Do not appeal');
        $this->post($decide, ['decision' => 'no_appeal'])->assertSessionHasErrors('no_appeal_reason');
        $this->post($decide, ['decision' => 'no_appeal', 'no_appeal_reason' => 'Findings of fact.'])->assertSessionHasNoErrors();
        $this->get($submissions)->assertOk()->assertDontSee($form, false);

        $decision = AppealAssessment::where('court_case_id', $court->id)->sole();
        $this->get(route('crime.appeal-assessments.show', $decision->id))->assertOk()->assertSee('Findings of fact.')->assertSee('Change decision');
        $this->get(route('crime.court-cases.show', $court->id))->assertOk()->assertSee('The AG decided not to appeal');

        // The DPP is told, and closes without the tick. The lawyer cannot appeal.
        $this->assertSame(1, $this->hod->notifications()->where('data', 'like', '%decided not to appeal%')->count());
        $row = $this->datatableRow($case, $this->hod);
        $this->assertTrue($row->can_close);
        $this->assertFalse($row->awaiting_ag_appeal);
        $this->assertNull($row->appeal_deadline);
        $this->assertEquals(0, $row->confirmed_grounds_count);
        $this->get(route('home'))->assertOk()->assertSee('Finished matters ready to close');
        $this->get(route('crime.criminalCase.show', $case->id))->assertOk()->assertSee('The AG decided not to appeal. The DPP closes the case.');
        $this->get(route('crime.caseTimeline', $case->id))->assertOk()->assertSee('AG Decided Not to Appeal');
        $this->get(route('crime.criminalCase.close', $case->id))->assertOk()->assertSee('Findings of fact.')->assertDontSee('name="no_appeal"', false);

        // The AG changes the decision: the case can no longer be closed.
        $this->actingAs($this->ag)->get($form)->assertOk()->assertSee('Findings of fact.');
        $this->post($decide, ['decision' => 'appeal', 'grounds' => ['Misdirection']])->assertSessionHasNoErrors();
        $this->assertSame(AppealAssessment::STATUS_ADVISED, $decision->fresh()->status);
        $this->assertTrue($decision->fresh()->has_grounds);
        $this->assertFalse($this->datatableRow($case, $this->hod)->can_close);
        $this->actingAs($this->ag)->post($decide, ['decision' => 'no_appeal', 'no_appeal_reason' => 'x'])->assertForbidden();

        $other = $this->makeCase();
        $lost = $this->addCourtCase($other, judged: true);
        $lost->update(['verdict' => 'dismissed']);
        $this->post(route('crime.appeal-assessments.advise.store', $lost->id), ['decision' => 'no_appeal', 'no_appeal_reason' => 'No error of law.']);
        $this->actingAs($this->hod)->post(route('crime.criminalCase.close.store', $other->id), [
            'closed_at' => now()->toDateString(), 'closure_notes' => 'Dismissed.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $other->fresh()->status);
    }

    // --- Appeals need a judgment -------------------------------------

    public function test_appeal_and_court_of_appeal_require_a_delivered_judgment(): void
    {
        $case = $this->makeCase();
        $this->approveByAg($case);
        $this->addCourtCase($case, judged: false);

        $this->assertFalse((bool) $this->datatableRow($case, $this->lawyer)->judged_court_case_count);

        // Defence appeal with no judgment -> blocked before validation.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), [
            'case_id' => $case->id, 'filing_date_type' => 'defendant',
        ])->assertForbidden();
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), [
            'case_id' => $case->id,
        ])->assertForbidden();

        // An earlier appeal's judgment is enough for the Court of Appeal.
        DB::table('appeal_details')->insert([
            'case_id' => $case->id, 'appeal_case_number' => 'APP-' . uniqid(), 'filing_date_source' => 'defendant', 'appeal_status' => 'dismissed',
            'judgment_delivered_date' => now()->subDay(), 'created_by' => $this->lawyer->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), ['case_id' => $case->id])
            ->assertStatus(302); // passes authorization, fails ordinary validation

        // The form opens on this case (no case to pick again) and shows the
        // appeal decision being taken further.
        $this->actingAs($this->lawyer)->get(route('crime.courtOfAppeal.create', $case->id))->assertOk()
            ->assertSee('Take a case to the Court of Appeal')
            ->assertSee('<input type="hidden" name="case_id" value="' . $case->id . '">', false)
            ->assertSee('The appeal decision is what goes to the Court of Appeal.')
            ->assertDontSee('Choose the case');
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), [
            'case_id' => $case->id, 'filing_date_source' => 'someone', 'appeal_filing_date' => now()->toDateString(),
        ])->assertSessionHasErrors('filing_date_source');
        $this->actingAs($this->lawyer)->post(route('crime.courtOfAppeal.store'), [
            'case_id' => $case->id, 'filing_date_source' => 'defendant', 'appeal_filing_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('court_of_appeals', ['case_id' => $case->id, 'filing_date_source' => 'defendant']);

        // The record page reads in words, with Edit only for those allowed.
        $coa = \App\Models\OAG\Crime\CourtOfAppeal::where('case_id', $case->id)->firstOrFail();
        $this->actingAs($this->lawyer)->get(route('crime.courtOfAppeal.show', $coa->id))->assertOk()
            ->assertSee('The accused (OAG responding)')
            ->assertSee('Awaiting decision')
            ->assertSee('How it got here')
            ->assertSee(route('crime.courtOfAppeal.edit', $coa->id), false)
            ->assertDontSee('Filing Date Source');
        $this->actingAs($this->registrar)->get(route('crime.courtOfAppeal.show', $coa->id))->assertOk()
            ->assertDontSee(route('crime.courtOfAppeal.edit', $coa->id), false);
        $this->actingAs($this->registrar)->get(route('crime.courtOfAppeal.edit', $coa->id))->assertForbidden();

        // Only the DPP can delete it.
        foreach ([$this->registrar, $this->lawyer, $this->ag] as $user) {
            $this->actingAs($user)->deleteJson(route('crime.courtOfAppeal.destroy', $coa->id))->assertForbidden();
        }
        $this->assertDatabaseHas('court_of_appeals', ['id' => $coa->id, 'deleted_at' => null]);

        // ...but not for a first appeal, which is against the court case's judgment.
        $this->actingAs($this->lawyer)->post(route('crime.appeal.store'), [
            'case_id' => $case->id, 'filing_date_type' => 'defendant',
        ])->assertForbidden();
    }

    // --- Registration --------------------------------------------------

    public function test_only_the_law_clerk_can_register_a_case(): void
    {
        $outsider = User::factory()->create(); // logged in, no criminal role

        // Procedure step 1: files are received only by the law clerk (Registrar).
        foreach ([$outsider, $this->ag, $this->hod, $this->lawyer] as $user) {
            $this->actingAs($user)->get(route('crime.criminalCase.create'))->assertForbidden();
            $this->actingAs($user)->post(route('crime.criminalCase.store'), [])->assertForbidden();
            $this->actingAs($user)->get(route('home'))->assertOk()->assertDontSee('Register a case');
        }

        $this->actingAs($this->registrar)->get(route('crime.criminalCase.create'))->assertOk()
            ->assertSee('Register a new case')->assertSee('DPP allocates')
            ->assertSee('value="' . now('Pacific/Tarawa')->format('Y-m-d') . '"', false);

        // The form's starting text is not a name; dates must make sense.
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $file = ['case_file_number' => 'NEW-' . uniqid(), 'date_file_received' => now()->toDateString(), 'island_id' => $islandId];
        $this->actingAs($this->registrar)->post(route('crime.criminalCase.store'), $file + ['case_name' => 'Republic vs '])
            ->assertSessionHasErrors(['case_name' => 'Add the accused\'s name after "Republic vs".']);
        $this->actingAs($this->registrar)->post(route('crime.criminalCase.store'), $file + [
            'case_name' => 'Republic vs Tom', 'date_of_incident' => now('Pacific/Tarawa')->addDay()->toDateString(),
        ])->assertSessionHasErrors('date_of_incident');
        $this->actingAs($this->registrar)->post(route('crime.criminalCase.store'), array_merge($file, [
            'case_name' => 'Republic vs Tom', 'date_file_received' => now('Pacific/Tarawa')->addDay()->toDateString(),
        ]))->assertSessionHasErrors('date_file_received');
        $this->actingAs($this->registrar)->post(route('crime.criminalCase.store'), $file + [
            'case_name' => 'Republic vs Tom', 'date_of_incident' => now()->subWeek()->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        // Step 2: the accused, on this case, listing who is already added.
        $newCase = CriminalCase::where('case_file_number', $file['case_file_number'])->firstOrFail();
        $this->actingAs($this->registrar)->get(route('crime.criminalCase.createAccused', $newCase->id))->assertOk()
            ->assertSee('Add the accused')->assertSee('Republic vs Tom')
            ->assertSee('Save and add victims')->assertDontSee('Already added');
        $this->actingAs($this->registrar)->post(route('crime.accused.store'), [
            'case_id' => $newCase->id, 'first_name' => 'Tom', 'last_name' => 'Teatao', 'gender' => 'Male',
            'date_of_birth' => '1990-01-01', 'island_id' => $islandId, 'add_another_accused' => '1',
        ])->assertRedirect(route('crime.criminalCase.createAccused', $newCase->id));
        $this->actingAs($this->registrar)->get(route('crime.criminalCase.createAccused', $newCase->id))->assertOk()
            ->assertSee('Already added')->assertSee('Tom Teatao')->assertSee('Add another accused');

        // Several accused at once: an incomplete one is named in the error
        // and nothing is saved; complete, they are saved together.
        $two = [
            ['first_name' => 'Mere', 'last_name' => 'Tabo', 'gender' => 'Female', 'date_of_birth' => '1995-05-05', 'island_id' => $islandId],
            ['first_name' => 'Ioane', 'last_name' => 'Kaure', 'gender' => 'Male', 'date_of_birth' => '', 'island_id' => $islandId],
        ];
        $this->actingAs($this->registrar)->post(route('crime.accused.store'), ['case_id' => $newCase->id, 'accused' => $two])
            ->assertSessionHasErrors(['accused.1.date_of_birth' => 'The Accused 2 — date of birth field is required.']);
        $this->assertSame(1, $newCase->accused()->count());
        $two[1]['date_of_birth'] = '2009-03-03';
        $this->actingAs($this->registrar)->post(route('crime.accused.store'), ['case_id' => $newCase->id, 'accused' => $two, 'continue_to_victim' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('crime.criminalCase.createVictim', $newCase->id))
            ->assertSessionHas('success', '2 accused added: Mere Tabo, Ioane Kaure. Now add the victims.');
        $this->assertSame(3, $newCase->accused()->count());

        // Step 3: the victims, several at once; then registration is done.
        $this->actingAs($this->registrar)->get(route('crime.criminalCase.createVictim', $newCase->id))->assertOk()
            ->assertSee('Add the victims')->assertSee('Mere Tabo')
            ->assertSee('Add another victim')
            ->assertSee('This case has victims')->assertSee('No victims on this file');

        // A file with no victim finishes registration without anyone added.
        $this->actingAs($this->registrar)->post(route('crime.victim.store'), ['case_id' => $newCase->id, 'no_victims' => '1'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('crime.criminalCase.show', $newCase->id))
            ->assertSessionHas('success', 'Registration is complete, with no victims recorded; the DPP will allocate the case to a lawyer.');
        $this->assertSame(0, $newCase->victims()->count());
        $victims = [
            ['first_name' => 'Tia', 'last_name' => 'Bwebwe', 'gender' => 'Female', 'date_of_birth' => now()->subYears(12)->toDateString(), 'island_id' => $islandId],
            ['first_name' => 'Kam', 'last_name' => 'Rabwa', 'gender' => 'Male', 'date_of_birth' => '1980-01-01', 'island_id' => ''],
        ];
        $this->actingAs($this->registrar)->post(route('crime.victim.store'), ['case_id' => $newCase->id, 'victims' => $victims])
            ->assertSessionHasErrors(['victims.1.island_id' => 'The Victim 2 — home island field is required.']);
        $this->assertSame(0, $newCase->victims()->count());
        $victims[1]['island_id'] = $islandId;
        $this->actingAs($this->registrar)->post(route('crime.victim.store'), ['case_id' => $newCase->id, 'victims' => $victims])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('crime.criminalCase.show', $newCase->id))
            ->assertSessionHas('success', '2 victims added: Tia Bwebwe, Kam Rabwa. Registration is complete; the DPP will allocate the case to a lawyer.');
        $this->assertSame(['Under 13', 'Above 18'], $newCase->victims()->orderBy('id')->pluck('age_group')->all());
        $this->actingAs($this->registrar)->get(route('home'))->assertOk()->assertSee('Register a case');
    }

    public function test_dashboard_shows_each_role_its_work_and_only_its_pages(): void
    {
        $case = $this->makeCase();
        $case->update(['status' => 'allocated']);

        // Lawyer: the allocated case is waiting on them; no registry or management links.
        $this->actingAs($this->lawyer)->get(route('home'))->assertOk()
            ->assertSee('Lawyer')
            ->assertSee('Cases allocated to you to accept or reject')
            ->assertSee('Your cases')
            ->assertSee('Republic vs Test')
            ->assertSee(route('crime.criminalCase.show', $case->id), false)
            ->assertSee('My cases')
            ->assertSee('Case reviews')
            ->assertSee('Submissions')
            ->assertSee('Court cases')
            ->assertSee('Appeals')
            ->assertSee('Court of Appeal')
            ->assertDontSee('Crime board')
            ->assertDontSee('Court hearings')
            ->assertDontSee('Register a case')
            ->assertDontSee('Registry dispatches')
            ->assertDontSee('Victims')
            // Reports is on the menu bar for everyone in the Division (a lawyer's covers their own cases), but is not one of a lawyer's tiles.
            ->assertDontSee('Statistics and returns')
            ->assertDontSee('Criminal Case Management Portal');

        // AG: approvals, appeals by the accused and reports; no lawyer pages.
        $this->actingAs($this->ag)->get(route('home'))->assertOk()
            ->assertSee('Attorney General')
            ->assertSee('For your approval')
            ->assertSee('Appeals by the accused')
            ->assertSee('Reports')
            ->assertSee('All clear')
            ->assertSee('Recent cases')
            ->assertDontSee('Case reviews')
            ->assertDontSee('Register a case');

        // Registry: registering, dispatching and court notices.
        $this->actingAs($this->registrar)->get(route('home'))->assertOk()
            ->assertSee('Registry')
            ->assertSee('Registry dispatches')
            ->assertSee('Court notices')
            ->assertDontSee('For your approval');

        // No criminal role: no crime links at all.
        $this->actingAs(User::factory()->create())->get(route('home'))->assertOk()
            ->assertSee('Use the menu above')
            ->assertDontSee('Waiting on you');
    }

    public function test_ages_are_fixed_at_the_case_date_and_shown_with_the_date_of_birth(): void
    {
        // makeCase(): received a year ago, no incident date.
        $case = $this->makeCase();
        $case->update(['status' => 'pending']);
        $islandId = $case->island_id;
        $dob = now()->subYears(40)->subMonths(6)->toDateString(); // 40 today, 39 a year ago

        $this->actingAs($this->registrar)->post(route('crime.accused.store'), ['case_id' => $case->id, 'accused' => [
            ['first_name' => 'Aroi', 'last_name' => 'Teiti', 'gender' => 'Male', 'date_of_birth' => $dob, 'island_id' => $islandId],
        ]])->assertSessionHasNoErrors();
        $this->actingAs($this->registrar)->post(route('crime.victim.store'), ['case_id' => $case->id, 'victims' => [
            ['first_name' => 'Nei', 'last_name' => 'Tabo', 'gender' => 'Female', 'date_of_birth' => now()->subYears(14)->subMonths(6)->toDateString(), 'island_id' => $islandId],
        ]])->assertSessionHasNoErrors();

        // Counted to when the file was received, not today.
        $this->assertSame('39', (string) $case->accused()->first()->age);
        $victim = $case->victims()->first();
        $this->assertSame('13', (string) $victim->age);
        $this->assertSame('Under 15', $victim->age_group);

        $this->actingAs($this->registrar)->get(route('crime.criminalCase.show', $case->id))->assertOk()
            ->assertSee('born ' . \Carbon\Carbon::parse($dob)->format('j M Y'))
            ->assertSee('39 when the file was received');

        // The edit form has the incident date; setting it recounts the ages
        // to the incident, and saving returns to the case.
        $this->actingAs($this->registrar)->get(route('crime.criminalCase.edit', $case->id))->assertOk()
            ->assertSee('Edit case details')->assertSee('Date of incident')
            ->assertSee('Add accused')->assertSee('Add victims')->assertSee('Aroi Teiti')
            ->assertDontSee('linear-gradient', false);
        $this->actingAs($this->registrar)->put(route('crime.criminalCase.update', $case->id), [
            'case_file_number' => $case->case_file_number, 'case_name' => $case->case_name, 'island_id' => $islandId,
            'date_file_received' => $case->date_file_received->toDateString(), 'date_of_incident' => now('Pacific/Tarawa')->addDay()->toDateString(),
        ])->assertSessionHasErrors('date_of_incident');
        $this->actingAs($this->registrar)->put(route('crime.criminalCase.update', $case->id), [
            'case_file_number' => $case->case_file_number, 'case_name' => $case->case_name, 'island_id' => $islandId,
            'date_file_received' => $case->date_file_received->toDateString(), 'date_of_incident' => now()->subYears(3)->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect(route('crime.criminalCase.show', $case->id));
        $this->assertSame('37', (string) $case->accused()->first()->age);
        $this->assertSame('11', (string) $case->victims()->first()->age);
        $this->assertSame('Under 13', $case->victims()->first()->age_group);
    }

    public function test_unused_case_statuses_are_rejected_by_the_database(): void
    {
        $case = $this->makeCase();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('cases')->where('id', $case->id)->update(['status' => 'courtcased']);
    }
}

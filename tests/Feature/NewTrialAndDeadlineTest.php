<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\AppealNotice;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtOfAppeal;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The last day to appeal a judgment, and new trials ordered on appeal. */
class NewTrialAndDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $dpp;
    private User $ag;
    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-08 01:00:00');

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
        $this->registrar = User::factory()->create()->assignRole('registrar');
    }

    private function judged(string $verdict, string $date = '2026-12-01'): array
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(), 'case_name' => 'Republic vs Again', 'date_file_received' => '2026-01-05',
            'island_id' => $islandId, 'lawyer_id' => $this->lawyer->id, 'status' => 'accepted', 'created_by' => $this->registrar->id,
        ]);
        $by = ['case_id' => $case->id, 'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now()];
        DB::table('ag_reviews')->insert($by + ['submitted_by' => $this->lawyer->id, 'submitted_at' => '2026-02-01', 'ag_decision' => 'approved', 'status' => 'approved', 'recommendation' => 'prosecute']);
        DB::table('registry_dispatches')->insert($by + ['date_dispatched' => '2026-03-01', 'dispatched_to' => 'High Court', 'dispatched_by' => $this->registrar->id]);
        $court = CourtCase::create(['case_id' => $case->id, 'charge_file_dated' => '2026-03-01', 'judgment_delivered_date' => $date, 'verdict' => $verdict, 'created_by' => $this->lawyer->id]);

        return [$case, $court];
    }

    private function row(CriminalCase $case): object
    {
        return app(CriminalCaseRepository::class)->getForDataTable('')->firstWhere('id', $case->id);
    }

    /** The accused appeals, it is allocated, and the lawyer records it. */
    private function accusedAppeals(CriminalCase $case, CourtCase $court, string $number = 'A1'): AppealDetail
    {
        $this->actingAs($this->registrar)->post(route('crime.appeal-notices.store'), [
            'case_id' => $case->id, 'court_case_id' => $court->id, 'received_date' => now('Pacific/Tarawa')->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->ag)->post(route('crime.appeal-notices.allocate', AppealNotice::latest('id')->value('id')), ['allocated_lawyer_id' => $this->lawyer->id])->assertSessionHasNoErrors();
        $this->assertSame('Appeal Allocated', $this->row($case)->case_status);
        $this->actingAs($this->lawyer)->get(route('crime.appeal.create', $case->id))->assertOk()->assertDontSee('name="court_outcome"', false)->assertSee('Record the appeal result');
        $this->post(route('crime.appeal.store'), [
            'case_id' => $case->id, 'appeal_case_number' => $number, 'filing_date_type' => 'defendant',
            'filing_date_value' => now('Pacific/Tarawa')->toDateString(), 'appeal_status' => 'pending',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return AppealDetail::where('appeal_case_number', $number)->firstOrFail();
    }

    private function recordResult(AppealDetail $appeal, ?string $outcome, ?string $date, string $status = 'pending')
    {
        return $this->actingAs($this->lawyer)->put(route('crime.appeal.update', $appeal->id), [
            'appeal_status' => $status, 'court_outcome' => $outcome, 'judgment_delivered_date' => $date,
        ]);
    }

    /** The trial and appeal steps of a timeline, in order. */
    private function stages($events): array
    {
        return collect($events)->pluck('stage')->intersect(['Court Case Filed', 'Court Case Judgment', 'Appeal Filed', 'New Trial Ordered'])->values()->all();
    }

    public function test_a_new_trial_puts_the_case_back_in_court(): void
    {
        [$case, $first] = $this->judged('guilty');
        $appeal = $this->accusedAppeals($case, $first);
        $today = now('Pacific/Tarawa')->toDateString();

        $this->recordResult($appeal, 'retrial', null)->assertSessionHasErrors('judgment_delivered_date');
        $this->recordResult($appeal, 'retrial', $today, 'appealed')->assertSessionHasErrors('appeal_status');
        $this->assertSame(1, CourtCase::count());
        $this->recordResult($appeal, 'retrial', $today)->assertSessionHasNoErrors()->assertSessionMissing('error');

        $trial = CourtCase::currentRound()->where('case_id', $case->id)->sole();
        $this->assertNotSame($first->id, $trial->id);
        $row = $this->row($case);
        $this->assertSame('New Trial', $row->case_status);
        $this->assertFalse($row->can_close);
        $this->assertNull($row->final_result);
        $this->assertSame(1, $this->registrar->notifications()->where('data', 'like', '%new trial%')->count());

        $this->get(route('crime.criminalCase.show', $case->id))->assertOk()->assertSeeInOrder(['High Court appeal', 'New trial ordered'])->assertDontSee('Result so far');

        // The earlier round stays on record but cannot be used again.
        $this->get(route('crime.court-cases.show', $trial->id))->assertOk()->assertSee('The court ordered this new trial on');
        $this->get(route('crime.court-cases.show', $first->id))->assertOk()->assertSee('replaced by a new trial');
        $this->get(route('crime.CourtCase.create', $case->id))->assertRedirect(route('crime.court-cases.show', $trial->id));
        $this->get(route('crime.appeal-notices.index'))->assertOk()->assertSee('New trial ordered');
        $this->get(route('crime.caseTimeline', $case->id))->assertOk()->assertViewHas('events', fn ($e) => $this->stages($e) === ['Court Case Filed', 'Court Case Judgment', 'Appeal Filed', 'New Trial Ordered']);
        $this->get(route('crime.relatedRecords', $case->id))->assertOk();
        $this->actingAs($this->dpp)->delete(route('crime.court-cases.destroy', $trial->id))->assertForbidden();
        $listed = collect($this->getJson(route('crime.court-cases.datatables'))->assertOk()->json('data'))->pluck('can_delete', 'id');
        $this->assertFalse($listed[$trial->id]);
        $this->assertTrue($listed[$first->id]);
        $this->delete(route('crime.appeal.destroy', $appeal->id))->assertForbidden();
        $this->get(route('crime.criminalCase.close', $case->id))->assertOk()->assertSee('still awaiting judgment');
        foreach (['outcomes', 'appeals', 'monthly'] as $report) {
            $this->get(route('crime.reports.show', $report))->assertOk();
        }
        $this->get(route('crime.reports.show', 'outcomes'))->assertSee('New trial ordered');

        // The new judgment stands, and everything after it works as for a first trial.
        $judge = fn ($date) => $this->actingAs($this->lawyer)->put(route('crime.court-cases.update', $trial->id), ['charge_file_dated' => '2026-03-01', 'judgment_delivered_date' => $date, 'verdict' => 'guilty']);
        $judge('2026-12-02')->assertSessionHasErrors('judgment_delivered_date');
        $this->travel(60)->days();
        $judge(now('Pacific/Tarawa')->toDateString())->assertSessionHasNoErrors();
        $this->assertSame('Judgment — Won', $this->row($case)->case_status);
        $this->assertTrue($this->row($case)->can_return_after_judgment);
        $this->actingAs($this->registrar)->get(route('crime.PoliceReturn.create', $case->id))->assertOk()->assertSee('The accused can appeal until');
        $this->recordResult($appeal, 'win', $today)->assertSessionHasErrors('court_outcome');
        $this->assertSame('retrial', $appeal->fresh()->court_outcome);

        // Even a second appeal, and a second new trial.
        $this->travel(1)->days();
        $second = $this->accusedAppeals($case, $trial, 'A2');
        $this->assertSame('Appealed', $this->row($case)->case_status);
        $this->recordResult($second, 'retrial', now('Pacific/Tarawa')->toDateString())->assertSessionHasNoErrors();
        $this->assertSame('New Trial', $this->row($case)->case_status);
        $this->assertSame($trial->id, $first->fresh()->retrial_id);
        $this->get(route('crime.caseTimeline', $case->id))->assertOk()->assertViewHas('events', fn ($e) => $this->stages($e) === [
            'Court Case Filed', 'Court Case Judgment', 'Appeal Filed', 'New Trial Ordered', 'Court Case Judgment', 'Appeal Filed', 'New Trial Ordered',
        ]);
    }

    public function test_a_new_trial_recorded_by_mistake_can_be_undone(): void
    {
        [$case, $first] = $this->judged('guilty');
        $appeal = $this->accusedAppeals($case, $first);
        $today = now('Pacific/Tarawa')->toDateString();

        $this->recordResult($appeal, 'retrial', $today)->assertSessionHasNoErrors();
        $this->recordResult($appeal, 'win', $today)->assertSessionHasNoErrors();

        $this->assertSame($first->id, CourtCase::sole()->id);
        $this->assertSame(0, AppealNotice::whereNotNull('retrial_id')->count() + AppealDetail::whereNotNull('retrial_id')->count() + CourtCase::whereNotNull('retrial_id')->count());
        $this->assertSame('win', $this->row($case)->final_result);
    }

    public function test_the_court_of_appeal_can_order_a_new_trial_after_an_appeal(): void
    {
        [$case, $first] = $this->judged('guilty');
        $appeal = $this->accusedAppeals($case, $first);
        $today = now('Pacific/Tarawa')->toDateString();
        $this->recordResult($appeal, 'lose', $today)->assertSessionHasNoErrors();
        $data = ['case_id' => $case->id, 'appeal_filing_date' => $today, 'filing_date_source' => 'court'];
        $this->post(route('crime.courtOfAppeal.store'), $data)->assertSessionHasNoErrors();
        $higher = CourtOfAppeal::sole();

        // Not from the lower appeal while the higher court is still deciding.
        $this->recordResult($appeal, 'retrial', $today)->assertSessionHasErrors('court_outcome');
        $this->assertSame('lose', $appeal->fresh()->court_outcome);

        $this->put(route('crime.courtOfAppeal.update', $higher->id), $data + ['judgment_delivered_date' => $today, 'court_outcome' => 'retrial'])->assertSessionHasNoErrors();
        $this->assertSame('New Trial', $this->row($case)->case_status);
        // Editing the earlier appeal does not disturb the new trial.
        $this->recordResult($appeal, 'lose', $today)->assertSessionHasNoErrors();
        $this->assertSame('New Trial', $this->row($case)->case_status);
        $this->get(route('crime.courtOfAppeal.index'))->assertOk()->assertSee('New trial ordered</span>', false);
        $this->get(route('crime.courtOfAppeal.show', $higher->id))->assertOk()->assertSee('New trial ordered');
        $this->get(route('crime.courtOfAppeal.edit', $higher->id))->assertOk();
    }

    public function test_the_last_day_to_appeal_is_shown_and_can_be_changed(): void
    {
        [$case, $court] = $this->judged('not_guilty');
        $show = fn (User $user) => $this->actingAs($user)->get(route('crime.criminalCase.show', $case->id))->assertOk();

        $show($this->lawyer)->assertSee('Last day for the OAG to appeal')->assertSee('31 Dec 2026')->assertSee('(23 days left)');
        $this->actingAs($this->ag)->get(route('crime.appeal-assessments.advise', $court->id))->assertOk()->assertSee('31 Dec 2026');
        $this->actingAs($this->dpp)->get(route('crime.criminalCase.close', $case->id))->assertOk()->assertSee('31 Dec 2026');

        $save = fn ($deadline) => $this->actingAs($this->lawyer)->put(route('crime.court-cases.update', $court->id), [
            'charge_file_dated' => '2026-03-01', 'judgment_delivered_date' => '2026-12-01', 'verdict' => 'not_guilty', 'appeal_deadline' => $deadline,
        ]);
        $save('2026-11-01')->assertSessionHasErrors('appeal_deadline');
        $save('2026-12-12')->assertSessionHasNoErrors();
        $this->get(route('crime.court-cases.edit', $court->id))->assertOk()->assertSee('value="2026-12-12"', false);
        $show($this->lawyer)->assertSee('(4 days left)');

        // Close: on the dashboards of those who must act, and no one else's.
        foreach ([$this->lawyer, $this->ag, $this->dpp] as $user) {
            $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('Last day to appeal is 12 Dec 2026');
        }
        $this->actingAs($this->registrar)->get(route('home'))->assertDontSee('Last day to appeal is');

        $this->travel(10)->days();
        $show($this->lawyer)->assertSee('The last day to appeal was');
        $this->get(route('home'))->assertDontSee('Last day to appeal is');
    }

    public function test_people_are_reminded_once_for_each_deadline(): void
    {
        [, $court] = $this->judged('not_guilty');
        $this->judged('guilty');
        $count = fn (User $user) => $user->notifications()->where('data', 'like', '%Last day for the OAG%')->count();

        $this->artisan('appeals:remind-deadline')->assertSuccessful();
        $this->assertSame(0, $count($this->lawyer));
        $this->travelTo('2026-12-26 12:00:00');
        $this->artisan('appeals:remind-deadline');
        $this->artisan('appeals:remind-deadline');
        foreach ([$this->lawyer, $this->ag, $this->dpp] as $user) {
            $this->assertSame(1, $count($user));
        }
        $this->assertSame(0, $count($this->registrar));

        // The court gave more time.
        $court->update(['appeal_deadline' => '2027-01-15']);
        $this->artisan('appeals:remind-deadline');
        $this->assertSame(1, $count($this->lawyer));
        $this->travelTo('2027-01-10 12:00:00');
        $this->artisan('appeals:remind-deadline');
        $this->assertSame(2, $count($this->lawyer));
    }
}

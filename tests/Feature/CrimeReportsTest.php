<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\User;
use App\Support\CrimeReports;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrimeReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $dpp;
    private User $lawyer;
    private User $other;
    private int $island;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->lawyer = User::factory()->create(['name' => 'Lawyer A'])->assignRole('user');
        $this->other = User::factory()->create(['name' => 'Lawyer B'])->assignRole('user');
        $this->island = DB::table('islands')->insertGetId(['island_name' => 'Abaiang', 'created_by' => $this->dpp->id]);

        $won = $this->makeCase('F-1', '=Republic vs Won', $this->lawyer, '2026-01-10');
        $lost = $this->makeCase('F-2', 'Republic vs Lost', $this->other, '2026-03-05');
        $this->makeCase('F-3', 'Republic vs New', null, '2025-06-01', 'pending');
        foreach ([[$won, 'guilty', '2026-04-01'], [$lost, 'not_guilty', '2026-05-01']] as [$case, $verdict, $date]) {
            CourtCase::create(['case_id' => $case->id, 'charge_file_dated' => '2026-03-20', 'verdict' => $verdict, 'judgment_delivered_date' => $date, 'created_by' => $this->dpp->id]);
        }
        foreach ([[$won, 'Ann', 17], [$lost, 'Ben', 40]] as [$case, $name, $age]) {
            DB::table('victims')->insert(['case_id' => $case->id, 'first_name' => $name, 'last_name' => 'Victim', 'gender' => 'Female', 'age' => $age, 'date_of_birth' => '2000-01-01', 'island_id' => $this->island, 'age_group' => $age < 18 ? 'Under 18' : 'Above 18', 'created_by' => $this->dpp->id]);
        }
        CourtHearing::create(['case_id' => $won->id, 'hearing_type' => 'PTC', 'hearing_date' => '2026-03-25', 'created_by' => $this->dpp->id]);
    }

    private function makeCase(string $file, string $name, ?User $lawyer, string $received, string $status = 'accepted'): CriminalCase
    {
        return CriminalCase::create(['case_file_number' => $file, 'case_name' => $name, 'lawyer_id' => $lawyer?->id, 'date_file_received' => $received, 'island_id' => $this->island, 'status' => $status, 'created_by' => $this->dpp->id]);
    }

    private function figures(string $key, array $filters = []): array
    {
        return app(CrimeReports::class)->run($key, $filters);
    }

    public function test_every_report_opens_with_and_without_data(): void
    {
        $this->actingAs($this->dpp)->get(route('crime.reports.index'))->assertOk()
            ->assertSee('Court outcomes')->assertDontSee('Recently Viewed');
        foreach (array_keys(CrimeReports::REPORTS) as $key) {
            $this->get(route('crime.reports.show', $key))->assertOk();
            $this->get(route('crime.reports.show', [$key, 'export' => 'csv']))->assertOk()->assertDownload();
            $this->get(route('crime.reports.show', [$key, 'from' => '1990-01-01', 'to' => '1990-12-31']))->assertOk()->assertSee('Nothing matches these filters.');
            $this->get(route('crime.reports.show', $key) . '?from=rubbish&island[]=x')->assertOk();
        }
        $this->get(route('crime.reports.show', 3))->assertRedirect(route('crime.reports.index'));
    }

    public function test_figures(): void
    {
        $this->actingAs($this->dpp);
        $this->assertSame([['Judgments', 2], ['Won', 1], ['Lost', 1], ['Success rate', '50%']], $this->figures('outcomes')['stats']);
        $this->assertSame('100%', $this->figures('outcomes', ['to' => '2026-04-01'])['stats'][3][1]);
        $this->assertSame('—', $this->figures('outcomes', ['to' => '2025-01-01'])['stats'][3][1]);

        $this->assertCount(2, $this->figures('cases', ['from' => '2026-01-10', 'to' => '2026-03-05'])['rows']);
        $this->assertSame(['F-3'], array_column($this->figures('cases', ['lawyer' => 'Not yet allocated'])['rows'], 'file'));
        $this->assertSame(['Not yet allocated', 1], $this->figures('workload')['stats'][3]);
        $this->assertSame(3, $this->figures('islands')['rows'][0]['total']);

        // Quiet months in between are shown as 0.
        $months = $this->figures('monthly', ['from' => '2026-01-01'])['rows'];
        $this->assertSame(['Jan 2026', 'Feb 2026', 'Mar 2026', 'Apr 2026', 'May 2026'], array_column($months, 'month'));
        $this->assertSame([1, 0, 1, 0, 0], array_column($months, 'received'));
        $this->assertSame([0, 0, 0, 1, 0], array_column($months, 'won'));

        $this->assertSame(['Under 18', 1], $this->figures('victims')['stats'][3]);
        $this->assertSame('Pre-Trial Conference (PTC)', $this->figures('hearings')['rows'][0]['type']);
    }

    public function test_appeal_results_count_in_the_reports(): void
    {
        $this->actingAs($this->dpp);
        $won = CriminalCase::where('case_file_number', 'F-1')->value('id');
        $lost = CriminalCase::where('case_file_number', 'F-2')->value('id');
        $appeal = \App\Models\OAG\Crime\AppealDetail::create(['case_id' => $won, 'appeal_case_number' => 'A-1', 'appeal_filing_date' => '2026-06-01',
            'filing_date_source' => 'defendant', 'appeal_status' => 'pending', 'created_by' => $this->dpp->id]);

        // Waiting: the trial result still counts.
        $row = fn (string $file) => collect($this->figures('outcomes')['rows'])->firstWhere('file', $file);
        $this->assertSame('50%', $this->figures('outcomes')['stats'][3][1]);
        $this->assertSame(['Guilty', 'Waiting', 'Won (guilty)'], [$row('F-1')['verdict'], $row('F-1')['appeal'], $row('F-1')['outcome']]);
        $this->assertSame('None', $row('F-2')['appeal']);
        $this->assertSame([['Appeals', 1], ['Won', 0], ['Lost', 0], ['No result yet', 1]], $this->figures('appeals')['stats']);

        // The accused wins: lost everywhere.
        $appeal->update(['judgment_delivered_date' => '2026-07-01', 'court_outcome' => 'lose']);
        $this->assertSame([['Judgments', 2], ['Won', 0], ['Lost', 2], ['Success rate', '0%']], $this->figures('outcomes')['stats']);
        $this->assertSame(['Guilty', 'Decided', 'Lost on appeal'], [$row('F-1')['verdict'], $row('F-1')['appeal'], $row('F-1')['outcome']]);
        $this->assertSame(2, $this->figures('monthly')['stats'][3][1]);
        $this->assertSame([0, 2], [$this->figures('islands')['rows'][0]['won'], $this->figures('islands')['rows'][0]['lost']]);

        // The Republic wins the lost case in the Court of Appeal (same id, other table).
        \App\Models\OAG\Crime\CourtOfAppeal::forceCreate(['id' => $appeal->id, 'case_id' => $lost, 'appeal_filing_date' => '2026-08-01', 'filing_date_source' => 'court',
            'judgment_delivered_date' => '2026-09-01', 'court_outcome' => 'win', 'created_by' => $this->dpp->id, 'updated_by' => $this->dpp->id]);
        $this->assertSame('Won on appeal', $row('F-2')['outcome']);
        $report = $this->figures('appeals');
        $this->assertSame([['Appeals', 2], ['Won', 1], ['Lost', 1], ['No result yet', 0]], $report['stats']);
        $this->assertSame(['Court of Appeal', 'First appeal'], array_column($report['rows'], 'court'));
        $this->assertSame(['The Republic', 'The accused'], array_column($report['rows'], 'by'));
        $this->assertCount(1, $this->figures('appeals', ['to' => '2026-06-30'])['rows']);

        // A dismissed appeal by the accused leaves the case won.
        $appeal->update(['appeal_status' => 'dismissed', 'judgment_delivered_date' => null, 'court_outcome' => null]);
        $this->assertSame('Won (guilty)', $row('F-1')['outcome']);
        $this->assertSame('100%', $this->figures('outcomes')['stats'][3][1]);
        $this->actingAs($this->lawyer)->get(route('crime.reports.show', 'appeals'))->assertOk()->assertDontSee('Republic vs Lost');
    }

    public function test_offences_count_a_case_once(): void
    {
        $category = DB::table('offence_categories')->insertGetId(['category_name' => 'Test category', 'created_by' => $this->dpp->id]);
        $offence = DB::table('offences')->insertGetId(['offence_name' => 'Test offence', 'offence_category_id' => $category, 'created_by' => $this->dpp->id]);
        $case = CriminalCase::where('case_file_number', 'F-1')->value('id');
        foreach ([0, 1] as $dv) {
            DB::table('case_offence')->insert(['case_id' => $case, 'offence_id' => $offence, 'category_id' => $category, 'is_domestic_violence' => $dv]);
        }
        $this->actingAs($this->dpp);
        $this->assertSame([['offence' => 'Test offence', 'category' => 'Test category', 'cases' => 1, 'dv' => 1]], $this->figures('offences')['rows']);
    }

    public function test_a_lawyer_reports_only_on_cases_they_can_open_and_outsiders_get_nothing(): void
    {
        $this->actingAs($this->lawyer)->get(route('crime.reports.show', 'victims'))->assertOk()->assertSee('Ann Victim')->assertDontSee('Ben Victim');
        $this->get(route('crime.reports.show', 'outcomes'))->assertOk()->assertDontSee('Republic vs Lost');
        $this->actingAs(User::factory()->create())->get(route('crime.reports.index'))->assertForbidden();
        $this->get(route('crime.reports.show', 'victims'))->assertForbidden();
    }

    public function test_reports_follow_the_same_rule_as_the_other_criminal_pages(): void
    {
        // A lawyer who is also the Registrar sees every case, as on the case list.
        $this->lawyer->assignRole('registrar');
        $this->actingAs($this->lawyer->fresh())->get(route('crime.reports.index'))->assertOk()->assertDontSee('cover only the cases given to you');
        $this->get(route('crime.reports.show', 'victims'))->assertSee('Ann Victim')->assertSee('Ben Victim');

        // A role added later, given a Division duty on the Permissions page, can open Reports.
        $deputy = \Spatie\Permission\Models\Role::create(['name' => 'deputy dpp', 'guard_name' => 'web']);
        $deputy->givePermissionTo('Allocate:Case');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs(User::factory()->create()->assignRole('deputy dpp'))->get(route('crime.reports.show', 'victims'))->assertOk()->assertSee('Ben Victim');

        // A plain lawyer is told the reports are only theirs.
        $this->actingAs($this->other)->get(route('crime.reports.index'))->assertSee('cover only the cases given to you');
    }

    public function test_csv_text_cannot_run_as_a_formula(): void
    {
        $csv = $this->actingAs($this->dpp)->get(route('crime.reports.show', ['cases', 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString("'=Republic vs Won", $csv);
    }
}

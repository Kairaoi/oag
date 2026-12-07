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

    public function test_csv_text_cannot_run_as_a_formula(): void
    {
        $csv = $this->actingAs($this->dpp)->get(route('crime.reports.show', ['cases', 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString("'=Republic vs Won", $csv);
    }
}

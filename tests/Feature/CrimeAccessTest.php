<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The Criminal Division sees every criminal case, a lawyer only their own,
 * and nobody else any. Goes through the routes themselves, so a page added
 * later is covered too.
 */
class CrimeAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $otherLawyer;
    private User $registrar;
    private CriminalCase $case;
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->otherLawyer = User::factory()->create()->assignRole('user');
        $this->registrar = User::factory()->create()->assignRole('registrar');

        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        // Record ids below differ from the case id, so mixing them up would show.
        $make = fn (?int $lawyerId) => CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(), 'case_name' => 'Republic vs Secret', 'date_file_received' => now()->subYear(),
            'island_id' => $islandId, 'lawyer_id' => $lawyerId, 'status' => 'accepted', 'created_by' => $this->registrar->id,
        ]);
        foreach (range(1, 3) as $i) {
            $make($this->otherLawyer->id)->update(['case_name' => 'Republic vs Open']);
        }
        $this->case = $make($this->lawyer->id);

        $today = now()->toDateString();
        $by = ['case_id' => $this->case->id, 'created_by' => $this->lawyer->id, 'created_at' => now(), 'updated_at' => now()];
        $person = $by + ['first_name' => 'Secretperson', 'last_name' => 'Test', 'gender' => 'Male', 'date_of_birth' => '1990-01-01', 'age' => 30, 'island_id' => $islandId];
        $add = fn (string $table, array $row) => DB::table($table)->insertGetId($row);
        $court = $add('court_cases', $by + ['charge_file_dated' => $today, 'judgment_delivered_date' => $today, 'verdict' => 'guilty']);
        $this->ids = [
            'CaseReview' => $add('case_reviews', $by + ['evidence_status' => 'sufficient_evidence', 'review_date' => now()]),
            'appeal-assessments' => $add('appeal_assessments', $by + ['court_case_id' => $court, 'status' => 'advised_by_ag', 'has_grounds' => true, 'lawyer_id' => $this->lawyer->id]),
            'accused' => $add('accused', $person),
            'victim' => $add('victims', $person),
            'court-cases' => $court,
            'ag-reviews' => $add('ag_reviews', $by + ['submitted_by' => $this->lawyer->id, 'submitted_at' => $today, 'ag_decision' => 'approved', 'status' => 'approved', 'recommendation' => 'prosecute']),
            'court-hearings' => $add('court_hearings', $by + ['hearing_date' => $today, 'hearing_type' => 'PTC']),
            'registry-dispatches' => $add('registry_dispatches', $by + ['date_dispatched' => $today, 'dispatched_to' => 'High Court', 'dispatched_by' => $this->registrar->id]),
            'court-notices' => $add('court_notices', $by + ['notice_type' => 'PTC', 'received_at' => now(), 'received_by' => $this->registrar->id]),
            'appeal' => $add('appeal_details', $by + ['appeal_case_number' => 'A1', 'appeal_filing_date' => $today, 'filing_date_source' => 'defendant', 'appeal_status' => 'pending']),
            'courtOfAppeal' => $add('court_of_appeals', $by + ['updated_by' => $this->lawyer->id, 'appeal_case_number' => 'Secret-C1', 'appeal_filing_date' => $today, 'filing_date_source' => 'defendant']),
            'police-returns' => $add('police_returns', $by + ['reason' => 'closure', 'date_returned' => $today, 'returned_by' => $this->registrar->id]),
            'appeal-notices' => $add('appeal_notices', array_diff_key($by, ['created_by' => 1]) + ['court_case_id' => $court, 'received_date' => $today, 'status' => 'with_ag', 'registered_by' => $this->registrar->id]),
        ];
    }

    /** Every criminal page that can be opened with a link. */
    private function pages()
    {
        return collect(Route::getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'crime.')
            && in_array('GET', $r->methods(), true) && $r->getName() !== 'crime.registry-dispatches.public-certificate');
    }

    private function fill($route, int $id): string
    {
        $uri = $route->getName() === 'crime.appeal-assessments.document' ? str_replace('{document}', 'judgment', $route->uri()) : $route->uri();

        return preg_replace('/\{[^}]+\}/', (string) $id, $uri);
    }

    public function test_outsiders_cannot_open_any_criminal_page(): void
    {
        $this->assertGreaterThan(60, $this->pages()->count());
        foreach ([User::factory()->create(), User::factory()->create()->assignRole('staff')] as $outsider) {
            $this->actingAs($outsider);
            foreach ($this->pages() as $route) {
                $url = $this->fill($route, $this->case->id);
                $this->assertSame(403, $this->get($url)->status(), $route->getName());
            }
            $this->get(route('home'))->assertOk()->assertDontSee(route('crime.boards.index'), false);
        }
    }

    public function test_a_lawyer_cannot_open_anything_on_another_lawyers_case(): void
    {
        $this->actingAs($this->otherLawyer);
        $checked = 0;
        foreach ($this->pages() as $route) {
            $section = explode('/', $route->uri())[1];
            if (! $route->parameterNames() || in_array($section, ['offence', 'category', 'island', 'reason', 'reports'], true)) {
                continue;
            }
            $onCase = preg_match('#/create(/|$)#', $route->uri()) && $section !== 'court-cases';
            $id = $onCase ? $this->case->id : ($this->ids[$section] ?? $this->case->id);
            $url = $this->fill($route, $id);
            $status = $this->get($url)->status();
            // Submission documents: none exist here, so "not found" comes first.
            $this->assertContains($status, $section === 'ag-reviews' && str_contains($url, '/documents/') ? [403, 404] : [403], $route->getName());
            $checked++;
        }
        $this->assertGreaterThan(35, $checked);

        // Nor start a record on it, nor open a case nobody has been given yet.
        $this->post(route('crime.court-hearings.store'), ['case_id' => $this->case->id])->assertForbidden();
        $this->case->update(['lawyer_id' => null]);
        $this->get(route('crime.criminalCase.show', $this->case->id))->assertForbidden();
    }

    public function test_lists_leave_out_other_lawyers_cases(): void
    {
        $lists = ['criminalCase.datatables', 'boards.index', 'accused.datatables', 'victim.datatables', 'court-hearings.datatables',
            'court-cases.datatables', 'registry-dispatches.datatables', 'court-notices.datatables', 'appeal.datatables',
            'courtOfAppeal.index', 'courtOfAppeal.create', 'appeal.create', 'ag-reviews.datatables', 'police-returns.index', 'appeal-notices.index'];
        $seen = fn (User $user, string $list) => (bool) preg_match('/Secret/', $this->actingAs($user)->get(route("crime.$list"))->assertOk()->getContent());

        foreach ($lists as $list) {
            $this->assertFalse($seen($this->otherLawyer, $list), $list);
            $this->assertTrue($seen($this->lawyer, $list), $list);
            if (! str_ends_with($list, '.create')) {
                $this->assertTrue($seen($this->registrar, $list), $list);
            }
        }
    }

    public function test_the_division_and_the_cases_lawyer_can_open_its_pages(): void
    {
        $deputy = User::factory()->create()->givePermissionTo('Allocate:Case');
        foreach ([$this->registrar, $this->lawyer, $deputy, User::factory()->create()->assignRole('ag'), User::factory()->create()->assignRole('dpp')] as $user) {
            $this->actingAs($user)->get(route('crime.criminalCase.show', $this->case->id))->assertOk();
            foreach (['accused', 'victim', 'court-hearings', 'registry-dispatches', 'appeal', 'courtOfAppeal', 'ag-reviews', 'police-returns', 'appeal-notices'] as $kind) {
                $this->assertSame(200, $this->get(route("crime.$kind.show", $this->ids[$kind]))->status(), $kind);
            }
        }
    }

    public function test_court_of_appeal_list_leaves_the_judgment_date_blank_until_there_is_one(): void
    {
        $list = fn (User $user) => $this->actingAs($user)->get(route('crime.courtOfAppeal.index'))->assertOk();
        $edit = route('crime.courtOfAppeal.edit', $this->ids['courtOfAppeal']);
        DB::table('court_of_appeals')->update(['appeal_filing_date' => '2026-03-02']);

        $list($this->lawyer)->assertSee($edit, false)->assertDontSee('title="Delete"', false)
            ->assertSeeInOrder(['2 Mar 2026', 'data-order="">—</td>', 'Awaiting judgment</span>'], false);
        $list($this->registrar)->assertDontSee($edit, false);

        DB::table('court_of_appeals')->update(['judgment_delivered_date' => '2026-05-04', 'court_outcome' => 'win']);
        $list(User::factory()->create()->assignRole('dpp'))->assertSee('title="Delete"', false)->assertSeeInOrder(['4 May 2026', 'Won</span>'], false);
    }
}

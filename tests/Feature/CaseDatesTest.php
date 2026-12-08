<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\Accused;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Victim;
use App\Models\User;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Impossible birth and incident dates, and when a case can still get court dates. */
class CaseDatesTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $dpp;
    private CriminalCase $case;
    private array $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CriminalJusticeSystemSeeder::class, RoleSeeder::class]);
        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->dpp = User::factory()->create()->assignRole('dpp');
        $this->case = CriminalCase::create([
            'case_file_number' => 'DATES-1', 'case_name' => 'Republic vs Dates', 'date_file_received' => '2026-03-01', 'date_of_incident' => '2006-02-12',
            'island_id' => DB::table('islands')->value('id'), 'lawyer_id' => $this->lawyer->id, 'status' => 'accepted', 'created_by' => $this->dpp->id,
        ]);
        $this->person = ['case_id' => $this->case->id, 'first_name' => 'Tio', 'last_name' => 'Test', 'gender' => 'Male', 'island_id' => $this->case->island_id];
        $this->actingAs($this->dpp);
    }

    public function test_nobody_can_be_born_after_the_incident(): void
    {
        $people = array_diff_key($this->person, ['case_id' => 1]);
        foreach (['accused' => Accused::class, 'victim' => Victim::class] as $kind => $model) {
            $list = $kind === 'victim' ? 'victims' : 'accused';
            $this->post(route("crime.$kind.store"), ['case_id' => $this->case->id, $list => [$people + ['date_of_birth' => '2009-02-10']]])
                ->assertSessionHasErrors("$list.0.date_of_birth");
            $this->assertStringContainsString('date of birth is after the incident (12 Feb 2006)', session('errors')->first());
            $this->assertSame(0, $model::count());

            // Born on the day itself is possible.
            $this->post(route("crime.$kind.store"), ['date_of_birth' => '2006-02-12'] + $this->person)->assertSessionHasNoErrors();
            $record = $model::sole();
            $this->put(route("crime.$kind.update", $record->id), ['date_of_birth' => '2006-02-13'] + $this->person)->assertSessionHasErrors('date_of_birth');
            $this->put(route("crime.$kind.update", $record->id), ['date_of_birth' => '1980-01-01'] + $this->person)->assertSessionHasNoErrors();
            $this->assertSame('26', (string) $record->fresh()->age);
        }

        $save = fn (string $incident) => $this->put(route('crime.criminalCase.update', $this->case->id), ['date_of_incident' => $incident, 'date_file_received' => '2026-03-01',
            'case_file_number' => 'DATES-1', 'case_name' => 'Republic vs Dates', 'island_id' => $this->case->island_id]);
        $save('1979-12-31')->assertSessionHasErrors('date_of_incident');
        $this->assertSame('2006-02-12', $this->case->fresh()->ageReferenceDate()->toDateString());
        $save('2026-02-12')->assertSessionHasNoErrors();
        $this->assertSame('46', (string) Victim::sole()->age);
    }

    public function test_dates_already_recorded_wrongly_are_pointed_out(): void
    {
        $show = fn () => $this->get(route('crime.criminalCase.show', $this->case->id))->assertOk();
        Accused::create($this->person + ['date_of_birth' => '2001-02-27', 'age' => '4', 'created_by' => $this->dpp->id]);
        Victim::create(['first_name' => 'Baka'] + $this->person + ['date_of_birth' => '2009-02-10', 'age' => '2', 'created_by' => $this->dpp->id]);

        $show()->assertSee('Check the dates')->assertSee('Tio Test, the accused, was only 4 years old when it happened (12 Feb 2006).')
            ->assertSee('Baka Test was born after the incident (12 Feb 2006).');
        $this->case->update(['date_of_incident' => '2026-02-12']);
        $show()->assertDontSee('Check the dates');
    }

    public function test_add_hearing_is_hidden_on_a_lost_case_until_there_is_an_appeal(): void
    {
        $this->actingAs($this->lawyer);
        $add = route('crime.court-hearings.create', ['case_id' => $this->case->id]);
        $hearing = CourtHearing::create(['case_id' => $this->case->id, 'hearing_type' => 'Judgment', 'hearing_date' => '2026-06-01', 'is_completed' => true, 'created_by' => $this->lawyer->id]);
        $offered = function (bool $yes) use ($add, $hearing) {
            foreach ([route('crime.criminalCase.show', $this->case->id), route('crime.court-hearings.show', $hearing->id)] as $url) {
                $page = $this->get($url)->assertOk();
                $yes ? $page->assertSee($add, false) : $page->assertDontSee($add, false);
            }
        };

        $offered(true);
        $court = CourtCase::create(['case_id' => $this->case->id, 'charge_file_dated' => '2026-04-01', 'judgment_delivered_date' => '2026-06-01', 'verdict' => 'guilty', 'created_by' => $this->lawyer->id]);
        $offered(true); // a sentencing may follow
        $court->update(['verdict' => 'not_guilty']);
        $offered(false);
        AppealDetail::create(['case_id' => $this->case->id, 'appeal_case_number' => 'A1', 'appeal_filing_date' => '2026-06-10', 'filing_date_source' => 'court', 'appeal_status' => 'pending', 'created_by' => $this->lawyer->id]);
        $offered(true);
        $this->case->update(['status' => 'closed']);
        $offered(false);
    }
}

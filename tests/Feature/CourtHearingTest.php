<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CourtNotice;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CourtHearingTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private CriminalCase $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Hearing',
            'date_file_received' => now()->subMonth(),
            'island_id' => DB::table('islands')->value('id'),
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->lawyer->id,
        ]);
        $this->actingAs($this->lawyer);
    }

    private function hearing(array $data = []): CourtHearing
    {
        return CourtHearing::create($data + [
            'case_id' => $this->case->id,
            'hearing_date' => today('Pacific/Tarawa')->addWeek(),
            'hearing_type' => 'PTC',
            'created_by' => $this->lawyer->id,
        ]);
    }

    private function listed(string $filter, string $search = ''): array
    {
        $columns = array_map(
            fn ($c) => ['data' => $c, 'name' => $c, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
            ['hearing_date', 'case_file_number', 'case_name', 'hearing_type']
        );
        $response = $this->getJson(route('crime.court-hearings.datatables', [
            'draw' => 1, 'start' => 0, 'length' => -1, 'filter' => $filter, 'columns' => $columns,
            'order' => [['column' => 0, 'dir' => 'asc']],
            'search' => ['value' => $search, 'regex' => 'false'],
        ]))->assertOk()->assertJsonMissingPath('error');

        return collect($response->json('data'))->where('case_id', $this->case->id)->pluck('id')->values()->all();
    }

    public function test_a_ptc_can_be_recorded_viewed_edited_and_deleted(): void
    {
        $this->get(route('crime.court-hearings.create', ['case_id' => $this->case->id]))
            ->assertOk()->assertSee('Pre-Trial Conference (PTC)')
            ->assertSee('value="' . $this->case->id . '" selected', false);

        $data = ['case_id' => $this->case->id, 'hearing_date' => today('Pacific/Tarawa')->addWeek()->toDateString(), 'hearing_type' => 'PTC', 'hearing_notes' => 'File witness list'];
        $this->post(route('crime.court-hearings.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $hearing = CourtHearing::where('case_id', $this->case->id)->firstOrFail();

        $this->get(route('crime.court-hearings.show', $hearing->id))->assertOk()->assertSee('File witness list');
        $this->get(route('crime.court-hearings.edit', $hearing->id))->assertOk()->assertSee($data['hearing_date']);
        $this->put(route('crime.court-hearings.update', $hearing->id), ['is_completed' => 1] + $data)
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($hearing->refresh()->is_completed);

        $this->delete(route('crime.court-hearings.destroy', $hearing->id))->assertRedirect(route('crime.court-hearings.index'));
        $this->assertSoftDeleted($hearing);
    }

    public function test_type_must_be_in_the_list_but_old_wording_survives_an_edit(): void
    {
        $data = ['case_id' => $this->case->id, 'hearing_date' => today('Pacific/Tarawa')->toDateString(), 'hearing_type' => 'pretrial thing'];
        $this->post(route('crime.court-hearings.store'), $data)->assertSessionHasErrors('hearing_type');

        $old = $this->hearing(['hearing_type' => 'pretrial thing']);
        $this->get(route('crime.court-hearings.edit', $old->id))->assertOk()->assertSee('pretrial thing');
        $this->put(route('crime.court-hearings.update', $old->id), $data)->assertSessionHasNoErrors();
    }

    public function test_list_filters_and_search(): void
    {
        $later = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->addMonth()]);
        $today = $this->hearing(['hearing_date' => today('Pacific/Tarawa')]);
        $past = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->subDay()]);
        $done = $this->hearing(['is_completed' => true]);
        $trial = $this->hearing(['hearing_type' => 'Trial']);

        $this->assertSame([$today->id, $later->id], $this->listed('upcoming_ptc'));
        $this->assertEqualsCanonicalizing([$later->id, $today->id, $trial->id], $this->listed('upcoming'));
        $this->assertEqualsCanonicalizing([$later->id, $today->id, $past->id, $done->id], $this->listed('ptc'));
        $this->assertCount(5, $this->listed(''));
        $this->assertCount(5, $this->listed('', $this->case->case_file_number));
        $this->assertCount(4, $this->listed('', 'ptc'));

        $this->get(route('crime.court-hearings.index', ['filter' => 'upcoming_ptc']))->assertOk()->assertSee('Upcoming PTC');
    }

    public function test_case_page_shows_its_ptc_dates(): void
    {
        $hearing = $this->hearing();

        $this->get(route('crime.criminalCase.show', $this->case->id))->assertOk()
            ->assertSee('Pre-Trial Conference (PTC)')
            ->assertSee($hearing->hearing_date->format('j M Y'));
    }

    public function test_only_the_assigned_lawyer_and_the_dpp_can_change_hearings(): void
    {
        $hearing = $this->hearing();
        $data = ['case_id' => $this->case->id, 'hearing_date' => today('Pacific/Tarawa')->toDateString(), 'hearing_type' => 'PTC'];
        $otherLawyer = User::factory()->create()->assignRole('user');

        foreach ([$otherLawyer, User::factory()->create()->assignRole('registrar'), User::factory()->create()->assignRole('ag'), User::factory()->create()] as $user) {
            $this->actingAs($user);
            $this->post(route('crime.court-hearings.store'), $data)->assertForbidden();
            $this->get(route('crime.court-hearings.edit', $hearing->id))->assertForbidden();
            $this->put(route('crime.court-hearings.update', $hearing->id), $data)->assertForbidden();
            $this->delete(route('crime.court-hearings.destroy', $hearing->id))->assertForbidden();
            // Another lawyer or an outsider cannot see it either.
            if (! $user->hasAnyRole(['registrar', 'ag'])) {
                $this->get(route('crime.court-hearings.show', $hearing->id))->assertForbidden();
                continue;
            }
            $this->get(route('crime.court-hearings.index'))->assertOk();
            $this->get(route('crime.court-hearings.show', $hearing->id))->assertOk()
                ->assertDontSee(route('crime.court-hearings.edit', $hearing->id));
            $this->assertFalse($this->canManageInList($hearing));
        }
        $this->get(route('crime.court-hearings.create'))->assertForbidden();
        $this->actingAs($otherLawyer)->get(route('crime.court-hearings.create'))->assertOk()
            ->assertDontSee('value="' . $this->case->id . '"', false);

        // A lawyer cannot move their hearing onto someone else's case.
        $otherCase = $this->case->replicate()->fill(['case_file_number' => 'TEST-' . uniqid()]);
        $otherCase->lawyer_id = $otherLawyer->id;
        $otherCase->save();
        $this->actingAs($this->lawyer);
        $this->assertTrue($this->canManageInList($hearing));
        $this->put(route('crime.court-hearings.update', $hearing->id), ['case_id' => $otherCase->id] + $data)->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('dpp'));
        $this->assertTrue($this->canManageInList($hearing));
        $this->post(route('crime.court-hearings.store'), $data)->assertRedirect();
        $this->put(route('crime.court-hearings.update', $hearing->id), $data)->assertRedirect();
        $this->delete(route('crime.court-hearings.destroy', $hearing->id))->assertRedirect();
        $this->assertSoftDeleted($hearing);
    }

    private function canManageInList(CourtHearing $hearing): bool
    {
        $rows = $this->getJson(route('crime.court-hearings.datatables', ['draw' => 1, 'start' => 0, 'length' => -1]))->assertOk()->json('data');

        return (bool) collect($rows)->firstWhere('id', $hearing->id)['can_manage'];
    }

    public function test_a_ptc_notice_leads_the_lawyer_to_add_the_ptc_date(): void
    {
        $registrar = User::factory()->create()->assignRole('registrar');
        $notice = CourtNotice::create([
            'case_id' => $this->case->id, 'notice_type' => 'PTC', 'received_at' => now(),
            'received_by' => $registrar->id, 'created_by' => $registrar->id,
        ]);

        $this->get(route('crime.court-notices.show', $notice->id))->assertOk()->assertSee('Add the PTC date');
        $this->get(route('crime.court-hearings.create', ['case_id' => $this->case->id, 'hearing_type' => 'PTC']))
            ->assertOk()->assertSee('value="PTC" selected', false);
        $this->actingAs($registrar)->get(route('crime.court-notices.show', $notice->id))->assertOk()->assertDontSee('Add the PTC date');
    }
}

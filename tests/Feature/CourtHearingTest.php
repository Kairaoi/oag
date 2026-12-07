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

    /** The ids on the list under one of its buttons, in order. */
    private function listed(string $filter = ''): array
    {
        $html = $this->get(route('crime.court-hearings.index'))->assertOk()->getContent();
        preg_match_all('#<tr data-filter="([^"]*)".*?court-hearings/(\d+)"#s', $html, $rows, PREG_SET_ORDER);

        return collect($rows)->filter(fn ($r) => $filter === '' || in_array($filter, explode(' ', $r[1]), true))->map(fn ($r) => (int) $r[2])->values()->all();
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
        $this->post(route('crime.court-hearings.store'), $data)->assertSessionHasErrors('hearing_date'); // the same one twice
        $update = route('crime.court-hearings.update', $hearing->id);
        $this->put($update, ['is_completed' => 1] + $data)->assertSessionHasErrors('hearing_date'); // still to come
        $this->put($update, ['is_completed' => 1, 'hearing_date' => today('Pacific/Tarawa')->toDateString()] + $data)
            ->assertSessionHasNoErrors()->assertRedirect(route('crime.court-hearings.show', $hearing->id));
        $this->assertTrue($hearing->refresh()->is_completed);

        $this->delete(route('crime.court-hearings.destroy', $hearing->id))->assertRedirect(route('crime.court-hearings.index'));
        $this->assertSoftDeleted($hearing);
    }

    public function test_the_form_offers_open_cases_and_keeps_an_old_verdict(): void
    {
        $create = fn (array $query = []) => $this->get(route('crime.court-hearings.create', $query))->assertOk();
        $option = 'Republic vs Hearing (' . $this->case->case_file_number . ')';
        $create()->assertSee($option)->assertDontSee('name="verdict"', false)->assertDontSee('name="is_completed"', false);
        $this->case->update(['status' => 'closed']);
        $create()->assertDontSee($option);
        $create(['case_id' => $this->case->id])->assertSee($option);

        $hearing = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->subDay(), 'is_completed' => true, 'has_verdict' => true, 'verdict' => 'guilty', 'sentencing_details' => 'Two years']);
        $update = fn (array $data) => $this->put(route('crime.court-hearings.update', $hearing->id), $data + [
            'case_id' => $this->case->id, 'hearing_type' => 'PTC', 'hearing_date' => $hearing->hearing_date->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->get(route('crime.court-hearings.edit', $hearing->id))->assertOk()->assertSee($option)->assertSee('name="verdict"', false)->assertSee('Two years');
        $update([]);
        $this->assertSame(['guilty', true], [$hearing->fresh()->verdict, $hearing->fresh()->is_completed]);
        $update(['verdict' => '', 'sentencing_details' => '', 'is_completed' => '0']);
        $this->assertFalse($hearing->fresh()->holdsVerdict());
        $this->assertFalse($hearing->fresh()->is_completed);
    }

    public function test_type_must_be_in_the_list_but_old_wording_survives_an_edit(): void
    {
        $data = ['case_id' => $this->case->id, 'hearing_date' => today('Pacific/Tarawa')->toDateString(), 'hearing_type' => 'pretrial thing'];
        $this->post(route('crime.court-hearings.store'), $data)->assertSessionHasErrors('hearing_type');

        $old = $this->hearing(['hearing_type' => 'pretrial thing']);
        $this->get(route('crime.court-hearings.edit', $old->id))->assertOk()->assertSee('pretrial thing');
        $this->put(route('crime.court-hearings.update', $old->id), $data)->assertSessionHasNoErrors();
    }

    public function test_list_order_and_filters(): void
    {
        $later = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->addMonth()]);
        $today = $this->hearing(['hearing_date' => today('Pacific/Tarawa')]);
        $past = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->subDay()]);
        $done = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->subDays(2), 'is_completed' => true]);
        $trial = $this->hearing(['hearing_type' => 'Trial']);

        $this->assertSame([$past->id, $today->id, $trial->id, $later->id, $done->id], $this->listed());
        $this->assertSame([$past->id], $this->listed('needed'));
        $this->assertSame([$today->id, $later->id], $this->listed('upcoming_ptc'));
        $this->assertSame([$today->id, $trial->id, $later->id], $this->listed('upcoming'));
        $this->assertSame([$past->id, $today->id, $later->id, $done->id], $this->listed('ptc'));

        $this->get(route('crime.court-hearings.index', ['filter' => 'upcoming_ptc']))->assertOk()
            ->assertSee('class="active" data-filter="upcoming_ptc"', false);

        // Nobody is chased about a case that is no longer active.
        $this->case->update(['status' => 'closed']);
        $this->assertSame([], $this->listed('needed'));
    }

    public function test_the_lawyer_records_what_happened(): void
    {
        $hearing = $this->hearing(['hearing_date' => today('Pacific/Tarawa')->subDay(), 'hearing_notes' => 'Betio High Court']);
        $future = $this->hearing();
        $show = route('crime.court-hearings.show', $hearing->id);
        $result = route('crime.court-hearings.result', $hearing->id);
        $waiting = 'Court hearings — record what happened';

        $registrar = User::factory()->create()->assignRole('registrar');
        $this->actingAs($registrar)->get($show)->assertOk()->assertSee('needs to record what happened')->assertDontSee($result, false);
        $this->get(route('home'))->assertDontSee($waiting);
        foreach ([$registrar, User::factory()->create()->assignRole('user'), User::factory()->create()->assignRole('ag')] as $user) {
            $this->actingAs($user)->post($result, ['result' => 'No'])->assertForbidden();
        }

        $this->actingAs($this->lawyer)->get(route('home'))->assertOk()->assertSee($waiting);
        $this->get(route('crime.court-hearings.index'))->assertSee($show . '#record', false)->assertDontSee(route('crime.court-hearings.show', $future->id) . '#record', false);
        $this->get($show)->assertOk()->assertSee($result, false);
        $this->post($result, ['result' => ''])->assertSessionHasErrors('result');
        $this->post(route('crime.court-hearings.result', $future->id), ['result' => 'Too early'])->assertSessionHasErrors('result');
        $this->assertFalse($future->fresh()->is_completed);

        $this->post($result, ['result' => 'Trial set for March'])->assertSessionHasNoErrors()->assertRedirect($show);
        $this->post($result, ['result' => 'Sent twice'])->assertSessionHasErrors('result');
        $hearing->refresh();
        $this->assertTrue($hearing->is_completed);
        $this->assertStringStartsWith('Betio High Court', $hearing->hearing_notes);
        $this->assertStringEndsWith('Trial set for March', $hearing->hearing_notes);
        $this->get($show)->assertOk()->assertSee('Add next hearing')->assertDontSee($result, false);
        $this->get(route('home'))->assertDontSee($waiting);

        $second = $this->hearing(['hearing_date' => today('Pacific/Tarawa')]);
        $this->actingAs(User::factory()->create()->assignRole('dpp'))
            ->post(route('crime.court-hearings.result', $second->id), ['result' => 'Adjourned'])->assertSessionHasNoErrors();
        $this->assertTrue($second->fresh()->is_completed);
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
        return str_contains($this->get(route('crime.court-hearings.index'))->assertOk()->getContent(), route('crime.court-hearings.edit', $hearing->id));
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

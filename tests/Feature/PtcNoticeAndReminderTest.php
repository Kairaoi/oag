<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CourtNotice;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\OAG\Crime\RegistryDispatch;
use App\Models\User;
use App\Notifications\PtcReminder;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PtcNoticeAndReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $lawyer;
    private CriminalCase $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);
        // 08:00 on 10 Dec in Tarawa, still 9 Dec in UTC.
        $this->travelTo('2026-12-09 20:00:00');

        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->case = CriminalCase::create([
            'case_file_number' => 'PTC-TEST', 'case_name' => 'Republic vs PTC', 'date_file_received' => '2026-11-01',
            'island_id' => Island::query()->value('id'), 'lawyer_id' => $this->lawyer->id, 'status' => 'accepted',
            'created_by' => $this->registrar->id,
        ]);
        RegistryDispatch::create([
            'case_id' => $this->case->id, 'date_dispatched' => '2026-11-20', 'dispatched_to' => 'High Court',
            'dispatched_by' => $this->registrar->id, 'created_by' => $this->registrar->id,
        ]);
    }

    private function log(array $data = [])
    {
        return $this->actingAs($this->registrar)->post(route('crime.court-notices.store'), $data + [
            'case_id' => $this->case->id, 'notice_type' => 'PTC', 'hearing_date' => '2026-12-20',
            'notice_details' => '9:00am', 'received_at' => now()->toDateTimeString(),
        ]);
    }

    private function ptc(string $date, array $data = []): CourtHearing
    {
        return CourtHearing::create($data + ['case_id' => $this->case->id, 'hearing_type' => 'PTC', 'hearing_date' => $date, 'created_by' => $this->lawyer->id]);
    }

    public function test_logging_a_ptc_notice_records_the_ptc_once(): void
    {
        $this->actingAs($this->registrar)->get(route('crime.court-notices.create', $this->case->id))->assertOk()->assertSee('Record a court notice');
        $this->log()->assertSessionHasNoErrors();
        $this->log()->assertSessionHasNoErrors();

        $hearing = CourtHearing::where('case_id', $this->case->id)->sole();
        $this->assertSame(['PTC', '2026-12-20', '9:00am'], [$hearing->hearing_type, $hearing->hearing_date->toDateString(), $hearing->hearing_notes]);

        // The date is already in, so the lawyer is not asked to add it.
        $notice = CourtNotice::firstOrFail();
        $this->actingAs($this->lawyer)->get(route('crime.court-notices.show', $notice->id))->assertOk()
            ->assertSee('Sunday 20 Dec 2026')->assertDontSee('Add the PTC date')->assertDontSee('This case also has a PTC on');
    }

    public function test_a_ptc_notice_needs_a_date_and_other_notices_ignore_it(): void
    {
        $this->log(['hearing_date' => ''])->assertSessionHasErrors('hearing_date');
        $this->log(['notice_type' => 'Other'])->assertSessionHasNoErrors();
        $this->assertNull(CourtNotice::sole()->hearing_date);
        $this->assertSame(0, CourtHearing::count());
    }

    public function test_a_hearing_notice_puts_its_date_in_court_hearings(): void
    {
        $this->ptc('2026-12-18');
        $notice = ['notice_type' => 'Hearing Notice', 'hearing_type' => 'Trial'];
        $this->log(['hearing_date' => ''] + $notice)->assertSessionHasErrors('hearing_date');
        $this->log(['hearing_type' => ''] + $notice)->assertSessionHasErrors('hearing_type');
        $this->assertSame(0, CourtNotice::count());

        $this->log($notice)->assertSessionHasNoErrors();
        $this->log($notice)->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20', CourtHearing::where('hearing_type', 'Trial')->sole()->hearing_date->toDateString());
        $this->assertSame(1, CourtHearing::where('hearing_type', 'PTC')->count());
        $this->actingAs($this->lawyer)->get(route('crime.court-notices.show', CourtNotice::first()->id))->assertOk()
            ->assertSee('Hearing date')->assertDontSee('Add the hearing date')->assertDontSee('This case also has a PTC on');
        $message = (new \App\Notifications\CourtNoticeGivenToLawyer(CourtNotice::first()))->toArray($this->lawyer)['message'];
        $this->assertStringContainsString('Hearing on 20 Dec 2026', $message);
    }

    public function test_a_postponed_ptc_is_pointed_out(): void
    {
        $this->ptc('2026-12-15');
        $this->log();
        $this->get(route('crime.court-notices.show', CourtNotice::sole()->id))->assertOk()
            ->assertSee('This case also has a PTC on')->assertSee('15 Dec 2026');
    }

    public function test_the_lawyer_is_reminded_once_within_three_days(): void
    {
        Notification::fake();
        $due = $this->ptc('2026-12-13');
        $this->ptc('2026-12-14');
        $this->ptc('2026-12-09');
        $this->ptc('2026-12-12', ['is_completed' => true]);

        $remind = fn () => $this->artisan('hearings:remind-ptc')->assertSuccessful()->run();
        $count = fn (User $user) => Notification::sent($user, PtcReminder::class, fn ($n, $channels) => $channels === ['database'])->count();
        $remind();
        $remind();
        $this->assertSame(1, $count($this->lawyer));

        // A new date, or a new lawyer, gets a new reminder.
        $due->refresh()->update(['hearing_date' => '2026-12-11']);
        $remind();
        $this->assertSame(2, $count($this->lawyer));
        $newLawyer = User::factory()->create()->assignRole('user');
        $this->case->update(['lawyer_id' => $newLawyer->id]);
        $remind();
        $this->assertSame(1, $count($newLawyer));
        $this->assertSame(2, $count($this->lawyer));
    }

    public function test_the_lawyer_is_reminded_of_every_kind_of_hearing(): void
    {
        foreach (['Trial' => 'Trial', 'Bail' => 'Bail hearing', 'Other' => 'Court hearing', 'PTC' => 'PTC'] as $type => $name) {
            $this->ptc('2026-12-12', ['hearing_type' => $type]);
            $this->artisan('hearings:remind-ptc')->assertSuccessful()->run();
            $messages = $this->lawyer->notifications()->get()->pluck('data.message');
            $this->assertContains("Reminder: $name on Saturday 12 Dec 2026 — Republic vs PTC.", $messages);
        }
        $this->assertCount(4, $messages);
    }

    public function test_closed_cases_get_no_reminder(): void
    {
        Notification::fake();
        $this->ptc('2026-12-12');
        $this->case->update(['status' => 'closed']);
        $this->artisan('hearings:remind-ptc')->assertSuccessful()->run();
        Notification::assertNothingSent();
    }

    public function test_the_reminder_shows_under_the_bell(): void
    {
        $hearing = $this->ptc('2026-12-12');
        $this->artisan('hearings:remind-ptc')->assertSuccessful()->run();
        $this->actingAs($this->lawyer)->getJson(route('notifications.index'))->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.message', 'Reminder: PTC on Saturday 12 Dec 2026 — Republic vs PTC.')
            ->assertJsonPath('notifications.0.url', route('crime.court-hearings.show', $hearing->id));
    }
}

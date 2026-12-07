<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CourtCasePagesTest extends TestCase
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

    private function courtCase(): CourtCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);
        $case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'Republic vs Court Pages',
            'date_file_received' => now()->subYear(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->registrar->id,
        ]);

        return CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->subMonths(3),
            'high_court_case_number' => 'HCCrC 24/2026',
            'judgment_delivered_date' => now()->subWeek(),
            'verdict' => 'not_guilty',
            'court_outcome' => 'lose',
            'created_by' => $this->lawyer->id,
        ]);
    }

    public function test_pages_show_readable_labels_and_only_allowed_actions(): void
    {
        $cc = $this->courtCase();

        // The list's data carries readable labels and per-row permissions.
        $row = $this->actingAs($this->registrar)->getJson(route('crime.court-cases.datatables'))->assertOk()->json('data.0');
        $this->assertSame('Not guilty', $row['verdict_label']);
        $this->assertSame('Lost', $row['outcome_label']);
        $this->assertFalse($row['can_edit']);
        $this->assertFalse($row['can_delete']);

        $dppRow = $this->actingAs($this->dpp)->getJson(route('crime.court-cases.datatables'))->json('data.0');
        $this->assertTrue($dppRow['can_edit']);
        $this->assertTrue($dppRow['can_delete']);

        // A lawyer sees only court cases on their own files.
        $this->assertCount(1, $this->actingAs($this->lawyer)->getJson(route('crime.court-cases.datatables'))->json('data'));
        $this->assertCount(0, $this->actingAs($this->otherLawyer)->getJson(route('crime.court-cases.datatables'))->json('data'));
        $this->actingAs($this->otherLawyer)->get(route('crime.court-cases.show', $cc->id))->assertForbidden();

        // Details page: labels, not raw values; Edit only for those allowed.
        $this->actingAs($this->lawyer)->get(route('crime.court-cases.show', $cc->id))->assertOk()
            ->assertSee('Republic vs Court Pages')
            ->assertSee('Verdict: Not guilty')
            ->assertSee('Lost')
            ->assertDontSee('not_guilty')
            ->assertDontSee('Court Outcome Details')
            ->assertSee(route('crime.court-cases.edit', $cc->id), false);
        $this->actingAs($this->registrar)->get(route('crime.court-cases.show', $cc->id))->assertOk()
            ->assertDontSee(route('crime.court-cases.edit', $cc->id), false);
    }

    public function test_only_the_cases_lawyer_or_dpp_edits_and_only_the_dpp_deletes(): void
    {
        $cc = $this->courtCase();
        $payload = [
            'charge_file_dated' => now()->subMonths(3)->toDateString(),
            'high_court_case_number' => 'HCCrC 25/2026',
            'judgment_delivered_date' => now()->subDay()->toDateString(),
            'verdict' => 'guilty',
            'court_outcome' => 'win',
            'is_appealed' => '0',
            'case_id' => 999999, // ignored: a court case stays with its criminal case
        ];

        foreach ([$this->registrar, $this->ag, $this->otherLawyer] as $user) {
            $this->actingAs($user)->get(route('crime.court-cases.edit', $cc->id))->assertForbidden();
            $this->actingAs($user)->put(route('crime.court-cases.update', $cc->id), $payload)->assertForbidden();
        }

        $this->actingAs($this->lawyer)->get(route('crime.court-cases.edit', $cc->id))->assertOk()
            ->assertSee('Not guilty')->assertDontSee('value="win" selected', false);
        $this->actingAs($this->lawyer)->put(route('crime.court-cases.update', $cc->id), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('crime.court-cases.show', $cc->id));
        $cc->refresh();
        $this->assertSame('guilty', $cc->verdict);
        $this->assertSame('win', $cc->court_outcome);
        $this->assertNotSame(999999, $cc->case_id);

        foreach ([$this->registrar, $this->lawyer, $this->ag] as $user) {
            $this->actingAs($user)->delete(route('crime.court-cases.destroy', $cc->id))->assertForbidden();
        }
        $this->actingAs($this->dpp)->delete(route('crime.court-cases.destroy', $cc->id))->assertRedirect(route('crime.court-cases.index'));
        $this->assertSoftDeleted('court_cases', ['id' => $cc->id]);
    }

    public function test_recording_a_court_case_once_and_checking_the_judgment(): void
    {
        $old = $this->courtCase();
        $case = $old->case;
        $old->forceDelete();
        DB::table('registry_dispatches')->insert([
            'case_id' => $case->id, 'date_dispatched' => now()->subMonth()->toDateString(), 'dispatched_to' => 'High Court Registry',
            'dispatched_by' => $this->registrar->id, 'created_by' => $this->registrar->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $create = route('crime.CourtCase.create', $case->id);
        $save = fn (array $judgment = []) => $this->actingAs($this->lawyer)->post(route('crime.court-cases.store'),
            $judgment + ['case_id' => $case->id, 'charge_file_dated' => now()->subMonth()->toDateString()]);

        $this->actingAs($this->otherLawyer)->get($create)->assertForbidden();
        $this->actingAs($this->lawyer)->get($create)->assertOk()->assertSee('The judgment has already been delivered');

        $day = now()->subDay()->toDateString();
        $save(['verdict' => 'guilty'])->assertSessionHasErrors('judgment_delivered_date');
        $save(['judgment_delivered_date' => $day])->assertSessionHasErrors('verdict');
        $save(['court_outcome' => 'win'])->assertSessionHasErrors('verdict');
        $save(['verdict' => 'guilty', 'judgment_delivered_date' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('judgment_delivered_date');
        // Before the Registry filed the charge, whatever date the request claims.
        $save(['verdict' => 'guilty', 'judgment_delivered_date' => now()->subMonths(2)->toDateString(), 'charge_file_dated' => '2020-01-01'])
            ->assertSessionHasErrors('judgment_delivered_date');
        $this->assertSame(0, CourtCase::where('case_id', $case->id)->count());

        $save()->assertSessionHasNoErrors();
        $cc = CourtCase::where('case_id', $case->id)->sole();
        $show = route('crime.court-cases.show', $cc->id);
        $this->get($show)->assertOk()->assertSee('Court case saved.');

        // A second click or an old tab does not make another record.
        $save()->assertRedirect($show);
        $this->get($show)->assertSee('already has a court record');
        $this->get($create)->assertRedirect($show);
        $this->assertSame(1, CourtCase::where('case_id', $case->id)->count());

        // The outcome follows the verdict; for "withdrawn" the lawyer chooses.
        $edit = fn (array $judgment) => $this->put(route('crime.court-cases.update', $cc->id),
            $judgment + ['charge_file_dated' => now()->subMonth()->toDateString(), 'judgment_delivered_date' => $day]);
        $edit(['verdict' => 'not_guilty', 'court_outcome' => 'win'])->assertSessionHasNoErrors();
        $this->assertSame('lose', $cc->fresh()->court_outcome);
        $edit(['verdict' => 'withdrawn', 'court_outcome' => ''])->assertSessionHasNoErrors();
        $this->assertNull($cc->fresh()->court_outcome);
        $edit(['verdict' => ''])->assertSessionHasErrors('verdict');

        // Removing a judgment entered by mistake removes its outcome too.
        $edit(['verdict' => 'guilty'])->assertSessionHasNoErrors();
        $edit(['verdict' => '', 'judgment_delivered_date' => ''])->assertSessionHasNoErrors();
        $this->assertNull($cc->fresh()->verdict);
        $this->assertNull($cc->fresh()->court_outcome);
    }
}

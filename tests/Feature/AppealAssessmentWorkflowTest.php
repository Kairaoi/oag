<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AppealAssessmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $lawyer;
    private User $otherLawyer;
    private User $hod;
    private User $ag;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([\Database\Seeders\CriminalJusticeSystemSeeder::class, \Database\Seeders\RoleSeeder::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $this->lawyer = User::factory()->create()->assignRole('user');
        $this->otherLawyer = User::factory()->create()->assignRole('user');
        $this->hod = User::factory()->create()->assignRole('dpp');
        $this->ag = User::factory()->create()->assignRole('ag');
    }

    private function makeCourtCase(bool $judgmentIssued = true): CourtCase
    {
        $islandId = DB::table('islands')->value('id') ?? DB::table('islands')->insertGetId(['name' => 'Test Island']);

        $case = CriminalCase::create([
            'case_file_number' => 'TEST-' . uniqid(),
            'case_name' => 'R v Test',
            'date_file_received' => now()->subYear(),
            'island_id' => $islandId,
            'lawyer_id' => $this->lawyer->id,
            'status' => 'accepted',
            'created_by' => $this->hod->id,
        ]);

        return CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => now()->subMonths(6),
            'judgment_delivered_date' => $judgmentIssued ? now()->subWeek() : null,
            'verdict' => 'not_guilty',
            'created_by' => $this->lawyer->id,
        ]);
    }

    public function test_ag_advises_dpp_passes_and_lawyer_records_the_outcome(): void
    {
        $courtCase = $this->makeCourtCase();

        // Lawyers no longer start a grounds assessment; the AG advises.
        $this->actingAs($this->lawyer)->get(route('crime.court-cases.show', $courtCase->id))
            ->assertOk()->assertDontSee('Assess grounds for appeal')->assertDontSee('Decide on an appeal');
        $this->actingAs($this->ag)->get(route('crime.court-cases.show', $courtCase->id))
            ->assertOk()->assertSee('Decide on an appeal');

        // A real upload whose type is read from its bytes, as on the server.
        $real = function (string $name, string $bytes) {
            $path = tempnam(sys_get_temp_dir(), 'up');
            file_put_contents($path, $bytes);
            return new UploadedFile($path, $name, null, null, true);
        };
        // Not a document: rejected with a message naming the file.
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $courtCase->id), [
            'grounds' => ['Judge misdirected on the law of self-defence'],
            'judgment_file' => $real('judgment.txt', 'plain text'),
        ])->assertSessionHasErrors(['judgment_file' => 'judgment.txt is not a PDF, Word document or image (pdf, doc, docx, jpg, png).']);
        $this->assertSame(0, AppealAssessment::where('court_case_id', $courtCase->id)->count());

        // A Word judgment the server can only read as binary data is accepted.
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $courtCase->id), [
            'grounds' => ['Judge misdirected on the law of self-defence', '', 'Verdict unsupported by the evidence'],
            'judgment_file' => $real('judgment.docx', str_repeat("\x9f\x03\x77\x00\xe1", 2048 / 4)),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->assertSame(AppealAssessment::STATUS_ADVISED, $assessment->status);
        $this->assertCount(2, $assessment->grounds, 'blank grounds are dropped');
        $this->assertFalse($assessment->canRecordOutcome());

        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id))->assertRedirect();
        $assessment->refresh();
        $this->assertSame(AppealAssessment::STATUS_CONFIRMED, $assessment->status);
        $this->assertNotSame('closed', $courtCase->case->fresh()->status);

        $this->actingAs($this->lawyer)->get(route('crime.appeal-assessments.show', $assessment->id))
            ->assertOk()->assertDontSee("Record the court's findings");

        // The findings wait until the appeal is lodged and its result recorded.
        $outcome = route('crime.appeal-assessments.outcome.edit', $assessment->id);
        $this->get($outcome)->assertForbidden();
        $this->approveByAg($courtCase);
        $today = now('Pacific/Tarawa')->toDateString();
        $filing = ['case_id' => $courtCase->case_id, 'appeal_filing_date' => $today];
        $html = $this->get(route('crime.courtOfAppeal.create', $courtCase->case_id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="who_court" value="court"\s+checked/', $html);
        $this->post(route('crime.courtOfAppeal.store'), $filing + ['filing_date_source' => 'defendant'])->assertSessionHasErrors('filing_date_source');
        $this->post(route('crime.courtOfAppeal.store'), $filing + ['filing_date_source' => 'court'])->assertSessionHasNoErrors();
        $this->get($outcome)->assertForbidden();
        $appeal = \App\Models\OAG\Crime\CourtOfAppeal::sole();
        $this->put(route('crime.courtOfAppeal.update', $appeal->id), $filing + ['filing_date_source' => 'court', 'judgment_delivered_date' => $today, 'court_outcome' => 'win'])
            ->assertSessionHasNoErrors()->assertRedirect($outcome);
        $this->get(route('crime.criminalCase.show', $courtCase->case_id))->assertOk()->assertSee("Record the court's findings");
        $this->get(route('home'))->assertOk()->assertSee('Appeal decided');
        $this->actingAs($this->hod)->get(route('crime.criminalCase.show', $courtCase->case_id))->assertOk()
            ->assertSee('Appeal Decided')->assertSee('The DPP closes the case.')->assertSee(route('crime.criminalCase.close', $courtCase->case_id), false);
        $this->actingAs($this->lawyer);
        $this->get(route('crime.appeal-assessments.show', $assessment->id))->assertOk()->assertSee("Record the court's findings")->assertSee('Court of Appeal: Won');
        $this->get($outcome)->assertOk()->assertSee('Partly upheld: the court agreed with some of it')->assertSee('Court of Appeal: Won')->assertDontSee('name="appeal_outcome"', false);

        $grounds = $assessment->grounds;
        $this->put(route('crime.appeal-assessments.outcome.update', $assessment->id), ['findings' => [$grounds[0]->id => ['court_finding' => 'upheld']]])
            ->assertSessionHasErrors(["findings.{$grounds[1]->id}.court_finding" => 'Choose a finding for ground 2.']);
        $this->assertNull($grounds[0]->fresh()->court_finding);
        $this->actingAs($this->lawyer)->put(route('crime.appeal-assessments.outcome.update', $assessment->id), [
            'findings' => [
                $grounds[0]->id => ['court_finding' => 'upheld', 'court_principles' => 'Self-defence direction must address honest belief.'],
                $grounds[1]->id => ['court_finding' => 'rejected', 'court_principles' => null],
            ],
        ])->assertRedirect();

        $assessment->refresh();
        $this->assertSame('upheld', $assessment->grounds[0]->court_finding);
        $this->assertSame('Self-defence direction must address honest belief.', $assessment->grounds[0]->court_principles);

        // Findings that do not fit the result are pointed out, not refused.
        $page = fn () => $this->get(route('crime.appeal-assessments.show', $assessment->id))->assertOk()->assertSee('What the court said');
        $page()->assertDontSee('Is this right?');
        $assessment->grounds()->update(['court_finding' => 'rejected']);
        $page()->assertSee('The appeal was won, but every ground is rejected');
        $appeal->update(['court_outcome' => 'lose']);
        $page()->assertDontSee('Is this right?');
        $assessment->grounds()->update(['court_finding' => 'upheld']);
        $page()->assertSee('The appeal was lost, but every ground is upheld');
        $this->get($outcome)->assertOk()->assertSee('The appeal was lost, but every ground is upheld');

        // Once the case is closed, saved findings are locked; a missing one can still be added.
        $page()->assertSee('Change the findings')->assertSee('Upheld: the court agreed');
        $courtCase->case->update(['status' => 'closed']);
        $page()->assertDontSee('Change the findings');
        $this->get($outcome)->assertForbidden();
        $grounds[1]->fresh()->update(['court_finding' => null]);
        $page()->assertSee("Record the court's findings");
        $this->get($outcome)->assertOk()->assertSee('Ground 2.')->assertDontSee('Ground 1.');
        $this->put(route('crime.appeal-assessments.outcome.update', $assessment->id), ['findings' => [
            $grounds[0]->id => ['court_finding' => 'rejected'], $grounds[1]->id => ['court_finding' => 'rejected'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['upheld', 'rejected'], $assessment->grounds()->pluck('court_finding')->all());
    }

    public function test_lawyer_grounds_assessment_route_is_gone(): void
    {
        foreach (['create', 'store', 'edit', 'update', 'hod-decision', 'ag-decision'] as $name) {
            $this->assertFalse(\Illuminate\Support\Facades\Route::has("crime.appeal-assessments.$name"), "crime.appeal-assessments.$name should not exist");
        }
    }

    public function test_ag_cannot_advise_before_judgment(): void
    {
        $pending = $this->makeCourtCase(judgmentIssued: false);
        $this->actingAs($this->ag)->get(route('crime.appeal-assessments.advise', $pending->id))->assertForbidden();
    }

    /** AG advises (with grounds) and the DPP passes it to the lawyer. */
    private function confirmAssessment(CourtCase $courtCase, array $extra = []): AppealAssessment
    {
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $courtCase->id), array_merge([
            'grounds' => ['Misdirection on the law'],
        ], $extra));
        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->actingAs($this->hod)->post(route('crime.appeal-assessments.dpp-pass', $assessment->id));

        return $assessment->fresh();
    }

    private function approveByAg(CourtCase $courtCase): void
    {
        DB::table('ag_reviews')->insert([
            'case_id' => $courtCase->case_id,
            'submitted_by' => $this->lawyer->id,
            'submitted_at' => now()->toDateString(),
            'ag_decision' => 'approved',
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function appealPayload(CourtCase $courtCase, string $party): array
    {
        return [
            'case_id' => $courtCase->case_id,
            'appeal_case_number' => 'APP-' . uniqid(),
            'filing_date_type' => $party,
            'filing_date_value' => now()->toDateString(),
            'appeal_status' => 'pending',
        ];
    }

    public function test_republic_appeal_requires_ag_confirmed_grounds_but_defence_appeal_does_not(): void
    {
        $courtCase = $this->makeCourtCase();
        $this->approveByAg($courtCase);

        // Republic (Appellant) without a confirmed assessment -> blocked.
        $this->actingAs($this->lawyer)
            ->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'court'))
            ->assertSessionHasErrors('filing_date_type');
        $this->assertDatabaseMissing('appeal_details', ['case_id' => $courtCase->case_id]);

        // Defence appeal -> no grounds needed, only the Registry/AG
        // allocation of the accused's appeal (procedure 15(3)).
        \App\Models\OAG\Crime\AppealNotice::create([
            'case_id' => $courtCase->case_id, 'court_case_id' => $courtCase->id, 'received_date' => now()->toDateString(),
            'status' => 'allocated', 'registered_by' => $this->lawyer->id, 'allocated_lawyer_id' => $this->lawyer->id,
            'allocated_by' => $this->lawyer->id, 'allocated_at' => now(),
        ]);
        $this->actingAs($this->lawyer)
            ->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'defendant'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeal_details', ['case_id' => $courtCase->case_id, 'filing_date_source' => 'defendant']);

        // After the AG confirms grounds, the Republic's appeal goes through.
        $this->confirmAssessment($courtCase);
        $this->actingAs($this->lawyer)
            ->post(route('crime.appeal.store'), $this->appealPayload($courtCase, 'court'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('appeal_details', ['case_id' => $courtCase->case_id, 'filing_date_source' => 'court']);
    }

    public function test_ag_can_attach_the_judgment_and_transcript(): void
    {
        Storage::fake('local');
        $courtCase = $this->makeCourtCase();

        // Only PDF/Word accepted.
        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $courtCase->id), [
            'grounds' => ['Misdirection'],
            'judgment_file' => UploadedFile::fake()->create('photo.exe', 10),
        ])->assertSessionHasErrors('judgment_file');

        $this->actingAs($this->ag)->post(route('crime.appeal-assessments.advise.store', $courtCase->id), [
            'grounds' => ['Misdirection'],
            'judgment_file' => UploadedFile::fake()->create('judgment.pdf', 200, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $assessment = AppealAssessment::where('court_case_id', $courtCase->id)->firstOrFail();
        $this->assertSame('judgment.pdf', $assessment->judgment_file_name);
        Storage::disk('local')->assertExists($assessment->judgment_file_path);
        $this->assertNull($assessment->transcript_file_path, 'uploads are optional');

        // The DPP and the lawyer can download the judgment the appeal is argued from.
        $this->actingAs($this->hod)->get(route('crime.appeal-assessments.document', [$assessment->id, 'judgment']))->assertOk();
        $this->actingAs($this->lawyer)->get(route('crime.appeal-assessments.document', [$assessment->id, 'judgment']))->assertOk();
        $this->actingAs($this->ag)->get(route('crime.appeal-assessments.document', [$assessment->id, 'transcript']))->assertNotFound();
    }

    public function test_legacy_appeal_grounds_text_is_read_only(): void
    {
        $courtCase = $this->makeCourtCase();
        $appealId = DB::table('appeal_details')->insertGetId([
            'case_id' => $courtCase->case_id,
            'appeal_case_number' => 'APP-' . uniqid(),
            'appeal_status' => 'pending',
            'filing_date_source' => 'defendant',
            'appeal_grounds' => 'Legacy free-text grounds',
            'created_by' => $this->lawyer->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->lawyer)->get(route('crime.appeal.edit', $appealId))
            ->assertOk()
            ->assertSee('Legacy free-text grounds')
            ->assertDontSee('name="appeal_grounds"', false);

        $this->actingAs($this->lawyer)->put(route('crime.appeal.update', $appealId), [
            'appeal_status' => 'pending',
            'appeal_grounds' => 'Overwritten',
        ]);
        $this->assertSame('Legacy free-text grounds', DB::table('appeal_details')->where('id', $appealId)->value('appeal_grounds'));
    }
}

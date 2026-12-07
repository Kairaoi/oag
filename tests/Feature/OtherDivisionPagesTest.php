<?php

namespace Tests\Feature;

use App\Models\OAG\Civil\CourtAttendance;
use App\Models\OAG\Civil2\ExternalCounsel;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Civil, Civil II, Drafting and Legal pages that used to fail when opened. */
class OtherDivisionPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private int $courtId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->courtId = DB::table('court_categories')->insertGetId(['name' => 'High Court Test', 'code' => 'HCT', 'created_by' => $this->user->id]);
        $this->actingAs($this->user);
    }

    public function test_court_attendance_can_be_viewed_and_edited(): void
    {
        $counsel = User::factory()->create(['name' => 'Opposing Person']);
        $caseId = DB::table('civil_cases')->insertGetId([
            'court_category_id' => $this->courtId,
            'case_type_id' => DB::table('case_types')->insertGetId(['name' => 'Land']),
            'year' => 2026, 'case_name' => 'A vs B', 'current_status' => 'Open', 'status_date' => '2026-01-01',
            'action_required' => 'None', 'monitoring_status' => 'Active',
        ]);
        $attendance = CourtAttendance::create([
            'civil_case_id' => $caseId, 'opposing_counsel_name' => $counsel->id, 'hearing_date' => '2026-12-15',
            'hearing_time' => '09:30', 'case_status' => 'Ongoing',
        ]);

        $this->get(route('civil.courtattendance.show', $attendance->id))->assertOk()
            ->assertSee('Opposing Person')->assertSee('15/12/2026')->assertSee('09:30');
        // The form must come back filled with values that its own validation accepts.
        $this->get(route('civil.courtattendance.edit', $attendance->id))->assertOk()
            ->assertSee('value="2026-12-15"', false)->assertSee('value="09:30"', false)
            ->assertSee('value="' . $counsel->id . '" selected', false);
        $this->put(route('civil.courtattendance.update', $attendance->id), [
            'civil_case_id' => $caseId, 'opposing_counsel_name' => $counsel->id, 'hearing_date' => '2026-12-16',
            'hearing_time' => '09:30', 'case_status' => 'Adjourned',
        ])->assertSessionHasNoErrors()->assertRedirect(route('civil.courtattendance.index'));
        $this->assertSame('Adjourned', $attendance->refresh()->case_status);
        $this->getJson(route('civil.courtattendance.datatables'))->assertOk()->assertJsonPath('data.0.hearing_date', '2026-12-16');
    }

    public function test_court_category_list_loads_and_searches(): void
    {
        foreach (['', 'hct'] as $search) {
            $response = $this->getJson(route('civil.courtcategory.datatables', ['search' => ['value' => $search]]))->assertOk();
            $this->assertContains('High Court Test', array_column($response->json('data'), 'name'));
        }
    }

    public function test_bill_counsel_and_legal_task_open(): void
    {
        $billId = DB::table('bills')->insertGetId([
            'name' => 'Fisheries Bill', 'receipt_date' => '2026-01-01', 'task' => 'Draft',
            'ministry_id' => DB::table('ministries')->insertGetId(['name' => 'Fisheries', 'code' => 'FISH-T']),
        ]);
        $counselId = DB::table('counsels')->insertGetId(['name' => 'Drafting Person', 'position' => 'DLD']);
        $taskId = DB::table('legal_tasks')->insertGetId(['date' => '2026-01-01', 'task' => 'Advise on lease', 'ministry' => 'Lands', 'legal_advice_meeting' => 'Legal Advice']);

        $this->get(route('draft.bills.show', $billId))->assertOk()->assertSee('Fisheries Bill');
        $this->get(route('draft.counsels.show', $counselId))->assertOk()->assertSee('Drafting Person');
        $this->followingRedirects()->get(route('legal.legal_tasks.show', $taskId))->assertOk()->assertSee('Advise on lease');
    }

    public function test_civil2_edit_keeps_an_external_counsel_external(): void
    {
        $externalId = DB::table('external_counsels')->insertGetId(['name' => 'Outside Lawyer']);
        $caseId = DB::table('civil2_cases')->insertGetId([
            'case_file_no' => 'C2-TEST', 'case_name' => 'C vs D', 'date_received' => '2026-01-01', 'date_opened' => '2026-01-01',
            'court_type_id' => $this->courtId, 'responsible_counsel_id' => $this->user->id,
            'cause_of_action_id' => DB::table('causes_of_action')->insertGetId(['name' => 'Tort']),
            'case_origin_type_id' => DB::table('case_origin_types')->insertGetId(['name' => 'Claim']),
        ]);
        DB::table('casse_counsels')->insert(['civil2_case_id' => $caseId, 'counsel_id' => $externalId, 'counsel_type' => ExternalCounsel::class, 'role' => 'defendant']);

        $this->get(route('civil2.cases.edit', $caseId))->assertOk()
            ->assertSee('data-type="external" selected>Outside Lawyer', false)
            ->assertSee('name="counsels[0][type]" value="external"', false);
    }

    public function test_appeal_lawyer_is_a_user(): void
    {
        $this->assertInstanceOf(User::class, (new AppealDetail())->lawyer()->getRelated());
    }
}

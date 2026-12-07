<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\Island;
use App\Models\User;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression test for oag/court_hearing/edit.blade.php, which was a
 * copy-pasted DataTables index page with no form and every route() call
 * missing the 'crime.' route-name prefix — GET .../court-hearings/{id}/edit
 * threw a RouteNotFoundException on the very first breadcrumb link, so the
 * Edit action 500'd for every user, every time.
 */
class CourtHearingEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_form_loads_and_updates_a_court_hearing(): void
    {
        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $lawyer = User::factory()->create()->assignRole('user');
        $islandId = Island::query()->value('id');

        $case = CriminalCase::create([
            'case_file_number' => 'HEARING-TEST-001',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Hearing Edit Test',
            'island_id' => $islandId,
            'lawyer_id' => $lawyer->id,
            'status' => 'accepted',
            'created_by' => $lawyer->id,
        ]);

        $hearing = CourtHearing::create([
            'case_id' => $case->id,
            'hearing_date' => now()->toDateString(),
            'hearing_type' => 'Mention',
            'created_by' => $lawyer->id,
        ]);

        // The bug: this used to throw RouteNotFoundException before any
        // assertion could even run.
        $this->actingAs($lawyer)
            ->get(route('crime.court-hearings.edit', $hearing->id))
            ->assertOk()
            ->assertSee('Edit court hearing')
            ->assertSee('Mention', false);

        $this->actingAs($lawyer)
            ->put(route('crime.court-hearings.update', $hearing->id), [
                'case_id' => $case->id,
                'hearing_date' => now()->toDateString(),
                'hearing_type' => 'Trial',
                'is_completed' => '1',
                'has_verdict' => '0',
            ])
            ->assertRedirect(route('crime.court-hearings.show', $hearing->id));

        $hearing->refresh();
        $this->assertSame('Trial', $hearing->hearing_type);
        $this->assertSame(1, (int) $hearing->is_completed);
        $this->assertSame($lawyer->id, $hearing->updated_by);
    }

    public function test_show_page_renders_the_hearing_not_an_island(): void
    {
        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $lawyer = User::factory()->create()->assignRole('user');
        $islandId = Island::query()->value('id');

        $case = CriminalCase::create([
            'case_file_number' => 'HEARING-TEST-002',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Hearing Show Test',
            'island_id' => $islandId,
            'lawyer_id' => $lawyer->id,
            'status' => 'accepted',
            'created_by' => $lawyer->id,
        ]);

        $hearing = CourtHearing::create([
            'case_id' => $case->id,
            'hearing_date' => now()->toDateString(),
            'hearing_type' => 'Mention',
            'created_by' => $lawyer->id,
        ]);

        // The bug: this view referenced $island (undefined here — the
        // controller only passes $hearing) and rendered Island Details.
        $this->actingAs($lawyer)
            ->get(route('crime.court-hearings.show', $hearing->id))
            ->assertOk()
            ->assertSee('Court hearing')
            ->assertSee('Mention', false)
            ->assertDontSee('Island Details');
    }
}

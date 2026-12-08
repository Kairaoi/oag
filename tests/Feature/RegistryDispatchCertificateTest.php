<?php

namespace Tests\Feature;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\Island;
use App\Models\User;
use Database\Seeders\CriminalJusticeSystemSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the Registry Dispatch Certificate rebuild — it now renders the
 * actual "Information by the Attorney-General" charge document (case
 * caption, numbered counts with Statement/Particular of Offence, AG
 * signature, "Charged by") instead of a generic certified-extract letter.
 * "Charged by" reads the case's allocated lawyer directly rather than a
 * manually-typed informant name — the lawyer working the case is who's
 * charging it on the Information document.
 */
class RegistryDispatchCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_certificate_renders_the_charge_document_with_counts_and_particulars(): void
    {
        $this->seed(CriminalJusticeSystemSeeder::class);
        $this->seed(RoleSeeder::class);

        $registrar = User::factory()->create()->assignRole('registrar');
        $dpp = User::factory()->create()->assignRole('dpp');
        $ag = User::factory()->create(['name' => 'Pauline Beiatau'])->assignRole('ag');
        $lawyer = User::factory()->create(['name' => 'Terenga Rimon'])->assignRole('user');
        $lawClerk = User::factory()->create()->assignRole('registrar');

        $islandId = Island::query()->value('id');
        $categoryId = \App\Models\OAG\Crime\OffenceCategory::query()->value('id');

        // 1. Registrar creates the case — the informant isn't known at
        // intake, only once the allocated lawyer drafts the brief (step 3).
        $this->actingAs($registrar)->post(route('crime.criminalCase.store'), [
            'case_file_number' => 'CERT-TEST-001',
            'date_file_received' => now()->toDateString(),
            'case_name' => 'Republic vs Tariboo Teatia',
            'island_id' => $islandId,
        ])->assertRedirect();

        $case = \App\Models\OAG\Crime\CriminalCase::where('case_file_number', 'CERT-TEST-001')->firstOrFail();

        $case->accused()->create([
            'first_name' => 'Tariboo',
            'last_name' => 'Teatia',
            'age' => 20,
            'date_of_birth' => now()->subYears(20)->toDateString(),
            'gender' => 'Male',
            'island_id' => $islandId,
            'created_by' => $registrar->id,
        ]);

        // 2. DPP allocates, lawyer accepts.
        $this->actingAs($dpp)->post(route('crime.criminalCase.allocateLawyer', $case->id), [
            'to_lawyer_id' => $lawyer->id,
            'reallocation_date' => now()->toDateString(),
        ])->assertRedirect();

        $this->actingAs($lawyer)->post(route('crime.criminalCase.accept', $case->id))->assertRedirect();

        // 3. Lawyer submits the brief with a statute reference and particulars per count.
        $this->actingAs($lawyer)->post(route('crime.CaseReview.store'), [
            'case_id' => $case->id,
            'evidence_status' => 'sufficient_evidence',
            'review_date' => now()->toDateString(),
            'offence_particulars' => 'Brief summary.',
            'recommendation' => 'prosecute',
            'offences' => [[
                'offence_name' => 'Sexual Intercourse involving a person under the age 15',
                'category_id' => $categoryId,
                'statute_reference' => 'section 135 (1) of the Penal Code, Cap 67',
                'particulars' => 'Tariboo Teatia, on the 23 April 2024 at Temaiku village, South Tarawa, engaged in sexual intercourse with a girl of 14 years old.',
            ]],
        ])->assertRedirect();

        $this->assertDatabaseHas('case_offence', [
            'case_id' => $case->id,
            'statute_reference' => 'section 135 (1) of the Penal Code, Cap 67',
        ]);

        // 3b. Lawyer submits the file (brief + draft charge) to the DPP.
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs($lawyer)->post(route('crime.ag-reviews.store'), [
            'case_id' => $case->id,
            'submitted_at' => now()->toDateString(),
            'submission_notes' => 'Brief for the DPP and AG.',
            'charge_files' => [\Illuminate\Http\UploadedFile::fake()->create('charge.pdf', 10, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $agReview = AgReview::where('case_id', $case->id)->firstOrFail();

        // The DPP previews the charge before deciding — same Count/Statement/
        // Particular layout as the final filed document, minus the parts
        // (court, date, AG signature) that aren't decided yet.
        $preview = $this->actingAs($dpp)->get(route('crime.ag-reviews.show', $agReview->id));
        $preview->assertOk();
        $preview->assertSee('The Republic v Tariboo Teatia');
        $preview->assertSee('Information by the Attorney-General');
        $preview->assertSee('Count 1');
        $preview->assertSee('contrary to section 135 (1) of the Penal Code, Cap 67');
        $preview->assertDontSee('IN THE HIGH COURT OF KIRIBATI');
        $preview->assertDontSee('Dated today the');

        // 4. DPP forwards to the AG, who previews the same charge and approves.
        $this->actingAs($dpp)->post(route('crime.ag-reviews.dpp-decision', $agReview->id), ['action' => 'forward'])
            ->assertSessionHasNoErrors();

        $agPreview = $this->actingAs($ag)->get(route('crime.ag-reviews.edit', $agReview->id));
        $agPreview->assertOk();
        $agPreview->assertSee('The Republic v Tariboo Teatia');
        $agPreview->assertSee('Count 1');
        $agPreview->assertSee('contrary to section 135 (1) of the Penal Code, Cap 67');
        $agPreview->assertDontSee('IN THE HIGH COURT OF KIRIBATI');

        $this->actingAs($ag)->put(route('crime.ag-reviews.update', $agReview->id), [
            'ag_decision' => 'approved',
            'decision_date' => now()->toDateString(),
            'ag_signature' => self::SIGNATURE,
        ])->assertSessionHasNoErrors();

        // The signature now prints on the charge on the submission page.
        $this->actingAs($dpp)->get(route('crime.ag-reviews.show', $agReview->id))
            ->assertOk()->assertSee('Signed by the AG')->assertSee(self::SIGNATURE, false);

        // 5. The Registrar (law clerk) files the charge — dispatched. The
        // form shows the approved, signed charge before filing.
        $this->actingAs($lawClerk)->get(route('crime.RegistryDispatch.create', $case->id))->assertOk()
            ->assertSee('File the charge in court')
            ->assertSee('Signed electronically by')
            ->assertSee('Information by the Attorney-General')
            ->assertSee(self::SIGNATURE, false);
        $this->actingAs($lawClerk)->post(route('crime.registry-dispatches.store'), [
            'case_id' => $case->id, 'date_dispatched' => now('Pacific/Tarawa')->addDay()->toDateString(), 'dispatched_to' => 'High Court Registry',
        ])->assertSessionHasErrors('date_dispatched');
        $response = $this->actingAs($lawClerk)->post(route('crime.registry-dispatches.store'), [
            'case_id' => $case->id,
            'date_dispatched' => now()->toDateString(),
            'dispatched_to' => 'High Court Registry', // the form's default
        ]);

        $dispatch = \App\Models\OAG\Crime\RegistryDispatch::where('case_id', $case->id)->firstOrFail();
        $response->assertRedirect(route('crime.registry-dispatches.show', $dispatch->id));

        // 6. The certificate is the actual charge document.
        $response = $this->actingAs($dpp)->get(route('crime.registry-dispatches.certificate', $dispatch->id));

        $response->assertOk();
        $response->assertSee('IN THE HIGH COURT OF KIRIBATI');
        $response->assertSee('The Republic v Tariboo Teatia');
        $response->assertSee('Information by the Attorney-General');
        $response->assertSee('Count 1');
        $response->assertSee('Sexual Intercourse involving a person under the age 15');
        $response->assertSee('contrary to section 135 (1) of the Penal Code, Cap 67');
        $response->assertSee('engaged in sexual intercourse with a girl of 14 years old', false);
        $response->assertSee('Pauline Beiatau');
        $response->assertSee('Attorney General');
        $response->assertSee('Charged by: Terenga Rimon');
        $response->assertSee(self::SIGNATURE, false);
        $response->assertSee('Signed electronically');
        // "High Court Registry" is where it is taken, not the court's name.
        $response->assertDontSee('HIGH COURT REGISTRY OF KIRIBATI');
        // Side panel: dispatch, signature, the court's copy and the share link.
        $response->assertSee('Filing certificate');
        $response->assertSee('Signed copy from the court');
        $response->assertDontSee('Record signed copy received'); // the DPP can't; the Registry can
        $this->actingAs($lawClerk)->get(route('crime.registry-dispatches.certificate', $dispatch->id))
            ->assertOk()->assertSee('Record signed copy received');
        $response->assertSee('Share with the High Court');

        // Once the court case number is known, it prints under the heading.
        \App\Models\OAG\Crime\CourtCase::create([
            'case_id' => $case->id, 'charge_file_dated' => now(), 'high_court_case_number' => 'HCCrC 31/2026', 'created_by' => $lawClerk->id,
        ]);
        $this->actingAs($dpp)->get(route('crime.registry-dispatches.certificate', $dispatch->id))
            ->assertOk()->assertSee('Criminal Case No. HCCrC 31/2026');

        // The dispatch page: where the charge is, and the Registry's next step.
        $this->actingAs($lawClerk)->get(route('crime.registry-dispatches.show', $dispatch->id))->assertOk()
            ->assertSee('Filed in court')->assertSee('Signed copy back')
            ->assertSee("Waiting for the court's signed copy", false)
            ->assertSee('HCCrC 31/2026')
            ->assertSee('Record a court notice');
        $this->actingAs($dpp)->get(route('crime.registry-dispatches.show', $dispatch->id))->assertOk()
            ->assertDontSee("Waiting for the court's signed copy", false)->assertDontSee('Record a court notice');
        $this->actingAs($lawClerk)->post(route('crime.registry-dispatches.copyReceived', $dispatch->id))->assertRedirect();
        $this->actingAs($lawClerk)->get(route('crime.registry-dispatches.show', $dispatch->id))->assertOk()
            ->assertDontSee("Waiting for the court's signed copy", false);

        // The public link shows the same document on its own.
        $public = \Illuminate\Support\Facades\URL::temporarySignedRoute('crime.registry-dispatches.public-certificate', now()->addDay(), ['id' => $dispatch->id]);
        $this->get($public)->assertOk()->assertSee('IN THE HIGH COURT OF KIRIBATI')->assertSee('Criminal Case No. HCCrC 31/2026')
            ->assertDontSee('Share with the High Court');
    }
}

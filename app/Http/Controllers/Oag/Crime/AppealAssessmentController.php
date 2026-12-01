<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Grounds-for-appeal assessment after a judgment/ruling:
 *
 *   lawyer records yes/no + grounds  ->  HOD (cm.admin) agrees or returns
 *   ->  AG (cm.ag) confirms or returns  ->  "no grounds" closes the case,
 *   "grounds" lets the lawyer later record the appeal outcome and the court's
 *   finding/principles on each ground.
 */
class AppealAssessmentController extends Controller
{
    use AuthorizesCriminalCase;

    public function create($courtCaseId)
    {
        $courtCase = CourtCase::with('case')->findOrFail($courtCaseId);
        $this->authorizeLawyer($courtCase);

        if ($existing = AppealAssessment::where('court_case_id', $courtCase->id)->first()) {
            return redirect()->route('crime.appeal-assessments.show', $existing->id)
                ->with('status', 'A grounds-for-appeal assessment already exists for this court case.');
        }

        if (! $courtCase->judgment_delivered_date) {
            return redirect()->route('crime.court-cases.show', $courtCase->id)
                ->with('error', 'Record the judgment delivered date on this court case before assessing grounds for appeal.');
        }

        return view('oag.crime.appeal_assessments.create', [
            'courtCase' => $courtCase,
            'assessment' => new AppealAssessment(['has_grounds' => null]),
            'seniorLawyers' => $this->lawyerOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(['court_case_id' => 'required|exists:court_cases,id']);

        $courtCase = CourtCase::with('case')->findOrFail($request->input('court_case_id'));
        $this->authorizeLawyer($courtCase);
        $this->assertJudgmentIssued($courtCase);

        abort_if(
            AppealAssessment::where('court_case_id', $courtCase->id)->exists(),
            422,
            'A grounds-for-appeal assessment already exists for this court case.'
        );

        $data = $this->validateAssessment($request);

        $assessment = DB::transaction(function () use ($data, $courtCase) {
            $assessment = AppealAssessment::create([
                'case_id' => $courtCase->case_id,
                'court_case_id' => $courtCase->id,
                'lawyer_id' => $courtCase->case->lawyer_id ?? auth()->id(),
                'senior_lawyer_id' => $data['senior_lawyer_id'] ?? null,
                'has_grounds' => (bool) $data['has_grounds'],
                'judgment_reviewed_date' => $data['judgment_reviewed_date'] ?? null,
                'transcript_status' => $data['transcript_status'] ?? null,
                'assessment_notes' => $data['assessment_notes'] ?? null,
                'status' => AppealAssessment::STATUS_PENDING_HOD,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $this->syncGrounds($assessment, $data);

            return $assessment;
        });

        $this->storeDocuments($assessment, $request);

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'Assessment submitted to the Head of Department for review.');
    }

    public function show($id)
    {
        $assessment = AppealAssessment::with(['case', 'courtCase', 'grounds', 'lawyer', 'seniorLawyer', 'hod', 'ag'])
            ->findOrFail($id);

        $user = auth()->user();
        abort_unless($user->hasAnyRole(['cm.user', 'cm.admin', 'cm.ag']), 403);

        return view('oag.crime.appeal_assessments.show', [
            'assessment' => $assessment,
            'canEdit' => $assessment->isEditableByLawyer() && $this->userCanActAsLawyer($assessment),
            'canHodDecide' => $assessment->status === AppealAssessment::STATUS_PENDING_HOD && $user->hasRole('cm.admin'),
            'canAgDecide' => $assessment->status === AppealAssessment::STATUS_PENDING_AG && $user->hasRole('cm.ag'),
            'canRecordOutcome' => $assessment->canRecordOutcome() && $this->userCanActAsLawyer($assessment),
            'canDppPass' => $assessment->status === AppealAssessment::STATUS_ADVISED && $user->hasRole('cm.admin'),
        ]);
    }

    /**
     * Procedure 16(1): on a lost case the AG can advise the DPP to lodge an
     * appeal, setting out the grounds.
     */
    public function adviseCreate($courtCaseId)
    {
        $courtCase = CourtCase::with('case')->findOrFail($courtCaseId);
        $this->assertAgCanAdvise($courtCase);

        if ($existing = AppealAssessment::where('court_case_id', $courtCase->id)->first()) {
            return redirect()->route('crime.appeal-assessments.show', $existing->id)
                ->with('status', 'Grounds for appeal are already being handled for this court case.');
        }

        return view('oag.crime.appeal_assessments.advise', compact('courtCase'));
    }

    public function adviseStore(Request $request, $courtCaseId)
    {
        $courtCase = CourtCase::with('case')->findOrFail($courtCaseId);
        $this->assertAgCanAdvise($courtCase);
        abort_if(AppealAssessment::where('court_case_id', $courtCase->id)->exists(), 403, 'Grounds for appeal are already being handled for this court case.');

        $data = $request->validate([
            'grounds' => 'required|array|min:1',
            'grounds.*' => 'nullable|string|max:5000',
            'ag_comments' => 'nullable|string|max:5000',
        ]);
        $grounds = array_values(array_filter(array_map('trim', $data['grounds']), 'strlen'));
        if (!$grounds) {
            return back()->withInput()->withErrors(['grounds' => 'Set out at least one ground of appeal.']);
        }

        $assessment = DB::transaction(function () use ($courtCase, $data, $grounds) {
            $assessment = AppealAssessment::create([
                'case_id' => $courtCase->case_id,
                'court_case_id' => $courtCase->id,
                'lawyer_id' => $courtCase->case->lawyer_id,
                'has_grounds' => true,
                'status' => AppealAssessment::STATUS_ADVISED,
                'ag_id' => auth()->id(),
                'ag_decision' => 'advised',
                'ag_comments' => $data['ag_comments'] ?? null,
                'ag_decided_at' => now(),
                'created_by' => auth()->id(),
            ]);
            foreach ($grounds as $i => $text) {
                $assessment->grounds()->create(['sort_order' => $i + 1, 'ground' => $text]);
            }

            return $assessment;
        });

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'Appeal advised. The DPP will pass the file to the assigned lawyer.');
    }

    /**
     * Procedure 16(2): the DPP returns the file to the assigned lawyer to
     * handle the appeal. This confirms the AG's grounds, so the lawyer can
     * file the Republic's appeal.
     */
    public function dppPass(Request $request, $id)
    {
        $assessment = AppealAssessment::findOrFail($id);
        abort_unless(auth()->user()->hasRole('cm.admin'), 403);
        abort_unless($assessment->status === AppealAssessment::STATUS_ADVISED, 403, 'This appeal advice is not waiting for the DPP.');

        $data = $request->validate(['comments' => 'nullable|string|max:5000']);

        $assessment->update([
            'status' => AppealAssessment::STATUS_CONFIRMED,
            'hod_id' => auth()->id(),
            'hod_decision' => 'agreed',
            'hod_comments' => $data['comments'] ?? null,
            'hod_decided_at' => now(),
            'updated_by' => auth()->id(),
        ]);

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'File passed to ' . ($assessment->lawyer->name ?? 'the assigned lawyer') . ' to lodge the appeal.');
    }

    /** AG only, on an active case whose judgment was lost (not guilty / dismissed). */
    private function assertAgCanAdvise(CourtCase $courtCase): void
    {
        abort_unless(auth()->user()->hasRole('cm.ag'), 403);
        abort_unless($courtCase->case && $courtCase->case->status === 'accepted', 403, 'Only an active case can be appealed.');
        abort_unless($courtCase->judgment_delivered_date, 403, 'No judgment has been delivered on this court case yet.');
        abort_unless(in_array($courtCase->verdict, ['not_guilty', 'dismissed'], true), 403, 'The AG advises appeals on lost cases (not guilty or dismissed).');
        abort_unless($courtCase->case->lawyer_id, 403, 'The case has no assigned lawyer to handle the appeal.');
    }

    public function edit($id)
    {
        $assessment = AppealAssessment::with(['courtCase.case', 'grounds'])->findOrFail($id);
        $this->authorizeLawyer($assessment->courtCase);
        abort_unless($assessment->isEditableByLawyer(), 403, 'This assessment is no longer editable.');

        return view('oag.crime.appeal_assessments.edit', [
            'courtCase' => $assessment->courtCase,
            'assessment' => $assessment,
            'seniorLawyers' => $this->lawyerOptions(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $assessment = AppealAssessment::with('courtCase.case')->findOrFail($id);
        $this->authorizeLawyer($assessment->courtCase);
        abort_unless($assessment->isEditableByLawyer(), 403, 'This assessment is no longer editable.');

        $data = $this->validateAssessment($request);

        DB::transaction(function () use ($assessment, $data) {
            // Editing (or resubmitting a returned assessment) always sends it
            // back to the start of the review chain.
            $assessment->update([
                'senior_lawyer_id' => $data['senior_lawyer_id'] ?? null,
                'has_grounds' => (bool) $data['has_grounds'],
                'judgment_reviewed_date' => $data['judgment_reviewed_date'] ?? null,
                'transcript_status' => $data['transcript_status'] ?? null,
                'assessment_notes' => $data['assessment_notes'] ?? null,
                'status' => AppealAssessment::STATUS_PENDING_HOD,
                'hod_id' => null,
                'hod_decision' => null,
                'hod_decided_at' => null,
                'ag_id' => null,
                'ag_decision' => null,
                'ag_decided_at' => null,
                'updated_by' => auth()->id(),
            ]);

            $this->syncGrounds($assessment, $data);
        });

        $this->storeDocuments($assessment, $request);

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'Assessment updated and resubmitted to the Head of Department.');
    }

    public function hodDecision(Request $request, $id)
    {
        abort_unless(auth()->user()->hasRole('cm.admin'), 403, 'Only the Head of Department can review this assessment.');

        $assessment = AppealAssessment::findOrFail($id);
        abort_unless($assessment->status === AppealAssessment::STATUS_PENDING_HOD, 422, 'This assessment is not awaiting HOD review.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['agreed', 'returned'])],
            'comments' => 'required_if:decision,returned|nullable|string',
        ], [
            'comments.required_if' => 'Please explain why the assessment is being returned.',
        ]);

        $assessment->update([
            'hod_id' => auth()->id(),
            'hod_decision' => $data['decision'],
            'hod_comments' => $data['comments'] ?? null,
            'hod_decided_at' => now(),
            'status' => $data['decision'] === 'agreed'
                ? AppealAssessment::STATUS_PENDING_AG
                : AppealAssessment::STATUS_RETURNED,
            'updated_by' => auth()->id(),
        ]);

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', $data['decision'] === 'agreed'
                ? 'Assessment sent to the Attorney General for confirmation.'
                : 'Assessment returned to the lawyer.');
    }

    public function agDecision(Request $request, $id)
    {
        abort_unless(auth()->user()->hasRole('cm.ag'), 403, 'Only the Attorney General can confirm this assessment.');

        $assessment = AppealAssessment::with('case')->findOrFail($id);
        abort_unless($assessment->status === AppealAssessment::STATUS_PENDING_AG, 422, 'This assessment is not awaiting AG confirmation.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['confirmed', 'returned'])],
            'comments' => 'required_if:decision,returned|nullable|string',
        ], [
            'comments.required_if' => 'Please explain why the assessment is being returned.',
        ]);

        $closedCase = false;

        DB::transaction(function () use ($assessment, $data, &$closedCase) {
            $assessment->update([
                'ag_id' => auth()->id(),
                'ag_decision' => $data['decision'],
                'ag_comments' => $data['comments'] ?? null,
                'ag_decided_at' => now(),
                'status' => $data['decision'] === 'confirmed'
                    ? AppealAssessment::STATUS_CONFIRMED
                    : AppealAssessment::STATUS_RETURNED,
                'updated_by' => auth()->id(),
            ]);

            // No grounds, confirmed by the AG: the matter ends here.
            if ($data['decision'] === 'confirmed' && ! $assessment->has_grounds && $assessment->case) {
                $assessment->case->update([
                    'status' => 'closed',
                    'closed_at' => now()->toDateString(),
                    'closed_by' => auth()->id(),
                    'closure_notes' => 'No grounds for appeal (confirmed by the Attorney General).'
                        . (! empty($data['comments']) ? ' ' . $data['comments'] : ''),
                    'updated_by' => auth()->id(),
                ]);
                $closedCase = true;
            }
        });

        $message = match (true) {
            $closedCase => 'Confirmed: no grounds for appeal. The case has been closed.',
            $data['decision'] === 'confirmed' => 'Confirmed: there are grounds for appeal. The appeal can now be lodged.',
            default => 'Assessment returned to the lawyer.',
        };

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)->with('status', $message);
    }

    public function editOutcome($id)
    {
        $assessment = AppealAssessment::with(['courtCase.case', 'grounds'])->findOrFail($id);
        $this->authorizeLawyer($assessment->courtCase, requireActionable: false);
        abort_unless($assessment->canRecordOutcome(), 403, 'The outcome can only be recorded for an AG-confirmed appeal with grounds.');

        return view('oag.crime.appeal_assessments.outcome', compact('assessment'));
    }

    public function updateOutcome(Request $request, $id)
    {
        $assessment = AppealAssessment::with(['courtCase.case', 'grounds'])->findOrFail($id);
        $this->authorizeLawyer($assessment->courtCase, requireActionable: false);
        abort_unless($assessment->canRecordOutcome(), 403, 'The outcome can only be recorded for an AG-confirmed appeal with grounds.');

        $groundIds = $assessment->grounds->pluck('id')->all();

        $data = $request->validate([
            'appeal_outcome' => ['required', Rule::in(array_keys(AppealAssessment::OUTCOMES))],
            'appeal_outcome_date' => 'required|date',
            'appeal_outcome_notes' => 'nullable|string',
            'findings' => 'array',
            'findings.*.court_finding' => ['nullable', Rule::in(array_keys(\App\Models\OAG\Crime\AppealAssessmentGround::FINDINGS))],
            'findings.*.court_principles' => 'nullable|string',
        ]);

        DB::transaction(function () use ($assessment, $data, $groundIds) {
            $assessment->update([
                'appeal_outcome' => $data['appeal_outcome'],
                'appeal_outcome_date' => $data['appeal_outcome_date'],
                'appeal_outcome_notes' => $data['appeal_outcome_notes'] ?? null,
                'updated_by' => auth()->id(),
            ]);

            foreach ($data['findings'] ?? [] as $groundId => $finding) {
                if (! in_array((int) $groundId, $groundIds, true)) {
                    continue;
                }
                $assessment->grounds->firstWhere('id', (int) $groundId)->update([
                    'court_finding' => $finding['court_finding'] ?? null,
                    'court_principles' => $finding['court_principles'] ?? null,
                ]);
            }
        });

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'Appeal outcome recorded.');
    }

    /**
     * Download an attached judgment/transcript. Files live on the private
     * local disk, so this route is the only way to reach them.
     */
    public function download($id, string $document)
    {
        abort_unless(auth()->user()->hasAnyRole(['cm.user', 'cm.admin', 'cm.ag']), 403);
        abort_unless(isset(AppealAssessment::DOCUMENTS[$document]), 404);

        $assessment = AppealAssessment::findOrFail($id);
        [$pathColumn, $nameColumn] = AppealAssessment::DOCUMENTS[$document];

        abort_unless($assessment->$pathColumn && Storage::disk('local')->exists($assessment->$pathColumn), 404);

        return Storage::disk('local')->download($assessment->$pathColumn, $assessment->$nameColumn);
    }

    // ------------------------------------------------------------------

    /**
     * Save any uploaded judgment/transcript, replacing (and deleting) the
     * previous file for that slot. Uploads are optional.
     */
    private function storeDocuments(AppealAssessment $assessment, Request $request): void
    {
        $changes = [];

        foreach (AppealAssessment::DOCUMENTS as $document => [$pathColumn, $nameColumn]) {
            $file = $request->file($document . '_file');
            if (! $file) {
                continue;
            }

            $old = $assessment->$pathColumn;
            $changes[$pathColumn] = $file->store('appeal-assessments/' . $assessment->id, 'local');
            $changes[$nameColumn] = $file->getClientOriginalName();

            if ($old && $old !== $changes[$pathColumn]) {
                Storage::disk('local')->delete($old);
            }
        }

        if ($changes) {
            $assessment->update($changes);
        }
    }

    private function validateAssessment(Request $request): array
    {
        $data = $request->validate([
            'has_grounds' => 'required|boolean',
            'senior_lawyer_id' => 'nullable|exists:users,id',
            'judgment_reviewed_date' => 'nullable|date',
            'transcript_status' => ['nullable', Rule::in(array_keys(AppealAssessment::TRANSCRIPT_STATUSES))],
            'assessment_notes' => 'nullable|string',
            'grounds' => 'array',
            'grounds.*' => 'nullable|string',
            'judgment_file' => 'nullable|file|mimes:pdf,doc,docx|max:20480',
            'transcript_file' => 'nullable|file|mimes:pdf,doc,docx|max:20480',
        ], [
            'judgment_file.mimes' => 'The judgment must be a PDF or Word document.',
            'transcript_file.mimes' => 'The transcript must be a PDF or Word document.',
            'has_grounds.required' => 'Please indicate whether there are grounds for appeal.',
        ]);

        $data['grounds'] = array_values(array_filter(
            array_map('trim', $data['grounds'] ?? []),
            fn ($g) => $g !== ''
        ));

        if ($data['has_grounds'] && count($data['grounds']) === 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'grounds' => 'List at least one ground — these are what will be filed with the higher court.',
            ]);
        }

        return $data;
    }

    private function syncGrounds(AppealAssessment $assessment, array $data): void
    {
        $assessment->grounds()->delete();

        if (! $data['has_grounds']) {
            return;
        }

        foreach ($data['grounds'] as $i => $text) {
            $assessment->grounds()->create(['sort_order' => $i + 1, 'ground' => $text]);
        }
    }

    private function authorizeLawyer(CourtCase $courtCase, bool $requireActionable = true): void
    {
        $user = auth()->user();
        abort_unless($user->hasAnyRole(['cm.user', 'cm.admin']), 403);
        abort_unless($courtCase->case, 404, 'The criminal case for this court case no longer exists.');

        $this->assertCanActOnCase($courtCase->case, $user);

        if ($requireActionable) {
            $this->assertCaseIsActionable($courtCase->case);
        }
    }

    private function userCanActAsLawyer(AppealAssessment $assessment): bool
    {
        $user = auth()->user();

        if ($user->hasRole('cm.admin')) {
            return true;
        }

        return $user->hasRole('cm.user')
            && (int) ($assessment->case->lawyer_id ?? $assessment->lawyer_id) === (int) $user->id;
    }

    private function assertJudgmentIssued(CourtCase $courtCase): void
    {
        if (! $courtCase->judgment_delivered_date) {
            abort(422, 'Record the judgment delivered date on the court case before assessing grounds for appeal.');
        }
    }

    private function lawyerOptions()
    {
        return User::role(['cm.user', 'cm.admin'])
            ->where('id', '!=', auth()->id())
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}

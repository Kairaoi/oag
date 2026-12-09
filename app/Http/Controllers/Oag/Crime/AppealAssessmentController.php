<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\CourtCase;
use App\Models\User;
use App\Notifications\AppealNeedsAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Grounds for appeal after a lost case (procedure step 16):
 *
 *   The AG decides not to appeal (the DPP then closes the case), or
 *   AG (DecideAppealGrounds) advises an appeal and sets out the grounds  ->  DPP (Allocate:Case)
 *   passes the file to the assigned lawyer  ->  the lawyer lodges the
 *   Republic's appeal, records its result there, and then the court's
 *   finding/principles on each ground here.
 *
 * Lawyers no longer start a grounds assessment themselves.
 */
class AppealAssessmentController extends Controller
{
    use AuthorizesCriminalCase;

    public function show($id)
    {
        $assessment = AppealAssessment::with(['case', 'courtCase', 'grounds', 'lawyer', 'seniorLawyer', 'hod', 'ag'])
            ->findOrFail($id);

        $user = auth()->user();
        abort_unless($user->hasAnyRole(['user', 'dpp', 'ag', 'super_admin']) || $user->can('Allocate:Case'), 403);

        return view('oag.crime.appeal_assessments.show', [
            'assessment' => $assessment,
            'canRecordOutcome' => $assessment->canRecordOutcome() && $this->userCanActAsLawyer($assessment),
            // The AG may still change a decision not to appeal while the case is open.
            'canChangeDecision' => $assessment->isNoAppeal() && ! $assessment->retrial_id
                && $assessment->case?->status === 'accepted' && $user->can('DecideAppealGrounds:Case'),
            'canDppPass' => $assessment->status === AppealAssessment::STATUS_ADVISED && $user->can('Allocate:Case'),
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

        $existing = AppealAssessment::where('court_case_id', $courtCase->id)->first();
        if ($existing && ! $existing->isNoAppeal()) {
            return redirect()->route('crime.appeal-assessments.show', $existing->id)
                ->with('status', 'Grounds for appeal are already being handled for this court case.');
        }

        return view('oag.crime.appeal_assessments.advise', compact('courtCase', 'existing'));
    }

    public function adviseStore(Request $request, $courtCaseId)
    {
        $courtCase = CourtCase::with('case')->findOrFail($courtCaseId);
        $this->assertAgCanAdvise($courtCase);
        $existing = AppealAssessment::where('court_case_id', $courtCase->id)->first();
        abort_if($existing && ! $existing->isNoAppeal(), 403, 'Grounds for appeal are already being handled for this court case.');

        $request->validate(['decision' => 'nullable|in:appeal,no_appeal']);
        if ($request->input('decision') === 'no_appeal') {
            return $this->storeNoAppeal($request, $courtCase);
        }

        $data = $request->validate([
            'grounds' => 'required|array|min:1',
            'grounds.*' => 'nullable|string|max:5000',
            'ag_comments' => 'nullable|string|max:5000',
            // The judgment (the transcript may be part of it) is what the
            // appeal is argued from; both optional.
            // PDF, Word (including files only recognisable by their name)
            // or a scanned image - see App\Rules\CaseDocument.
            'judgment_file' => ['nullable', 'file', 'max:20480', new \App\Rules\CaseDocument],
            'transcript_file' => ['nullable', 'file', 'max:20480', new \App\Rules\CaseDocument],
        ]);
        $grounds = array_values(array_filter(array_map('trim', $data['grounds']), 'strlen'));
        if (!$grounds) {
            return back()->withInput()->withErrors(['grounds' => 'Set out at least one ground of appeal.']);
        }

        $assessment = DB::transaction(function () use ($courtCase, $data, $grounds) {
            $assessment = AppealAssessment::updateOrCreate(['court_case_id' => $courtCase->id], [
                'case_id' => $courtCase->case_id,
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
        $this->storeDocuments($assessment, $request);
        AppealNeedsAction::send(\App\Support\CaseSteps::people('Allocate:Case'), $courtCase->case,
            'The AG advised an appeal. Pass the file to the lawyer', route('crime.appeal-assessments.show', $assessment->id));

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'Appeal advised. The DPP will pass the file to the assigned lawyer.');
    }

    /** The AG decides not to appeal: the DPP is told and can close the case. */
    private function storeNoAppeal(Request $request, CourtCase $courtCase)
    {
        $data = $request->validate(['no_appeal_reason' => 'required|string|max:5000'], [
            'no_appeal_reason.required' => 'Write the reason for not appealing.',
        ]);

        $assessment = AppealAssessment::updateOrCreate(['court_case_id' => $courtCase->id], [
            'case_id' => $courtCase->case_id,
            'lawyer_id' => $courtCase->case->lawyer_id,
            'has_grounds' => false,
            'status' => AppealAssessment::STATUS_CONFIRMED,
            'ag_id' => auth()->id(),
            'ag_decision' => 'no_appeal',
            'ag_comments' => $data['no_appeal_reason'],
            'ag_decided_at' => now(),
            'created_by' => auth()->id(),
        ]);
        AppealNeedsAction::send(\App\Support\CaseSteps::people('Close:Case'), $courtCase->case,
            'The AG decided not to appeal. You can close the case', route('crime.criminalCase.close', $courtCase->case_id));

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'Decision saved: no appeal. The DPP has been told and can close the case.');
    }

    /**
     * Procedure 16(2): the DPP returns the file to the assigned lawyer to
     * handle the appeal. This confirms the AG's grounds, so the lawyer can
     * file the Republic's appeal.
     */
    public function dppPass(Request $request, $id)
    {
        $assessment = AppealAssessment::findOrFail($id);
        abort_unless(auth()->user()->can('Allocate:Case'), 403);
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

        // The lawyer on the case now, who is the one able to lodge it.
        if ($case = $assessment->case) {
            AppealNeedsAction::send(User::whereKey($case->lawyer_id)->get(), $case,
                'The DPP passed you an appeal to lodge', route('crime.criminalCase.show', $case->id));
        }

        return redirect()->route('crime.appeal-assessments.show', $assessment->id)
            ->with('status', 'File passed to ' . ($assessment->lawyer->name ?? 'the assigned lawyer') . ' to lodge the appeal.');
    }

    /** AG only, on an active case whose judgment was lost (not guilty / dismissed). */
    private function assertAgCanAdvise(CourtCase $courtCase): void
    {
        abort_unless(auth()->user()->can('DecideAppealGrounds:Case'), 403);
        abort_unless($courtCase->case && $courtCase->case->status === 'accepted', 403, 'Only an active case can be appealed.');
        abort_if((bool) $courtCase->retrial_id, 403, 'A new trial was ordered, so this judgment can no longer be appealed.');
        abort_unless($courtCase->judgment_delivered_date, 403, 'No judgment has been delivered on this court case yet.');
        abort_unless(in_array($courtCase->verdict, ['not_guilty', 'dismissed'], true), 403, 'The AG advises appeals on lost cases (not guilty or dismissed).');
        abort_unless($courtCase->case->lawyer_id, 403, 'The case has no assigned lawyer to handle the appeal.');
    }

    public function editOutcome($id)
    {
        $assessment = AppealAssessment::with(['courtCase.case', 'grounds'])->findOrFail($id);
        $this->authorizeLawyer($assessment->courtCase, requireActionable: false);
        abort_unless($assessment->canRecordOutcome(), 403, $this->whyNoFindings($assessment));

        return view('oag.crime.appeal_assessments.outcome', compact('assessment'));
    }

    public function updateOutcome(Request $request, $id)
    {
        $assessment = AppealAssessment::with(['courtCase.case', 'grounds'])->findOrFail($id);
        $this->authorizeLawyer($assessment->courtCase, requireActionable: false);
        abort_unless($assessment->canRecordOutcome(), 403, $this->whyNoFindings($assessment));

        $groundIds = $assessment->groundsToRecord()->pluck('id')->all();

        // Every ground needs a finding ("Not determined" when the court left it open).
        $rules = ['findings' => 'required|array', 'findings.*.court_principles' => 'nullable|string'];
        $messages = [];
        foreach ($assessment->groundsToRecord() as $i => $ground) {
            $groundId = $ground->id;
            $rules["findings.$groundId.court_finding"] = ['required', Rule::in(array_keys(\App\Models\OAG\Crime\AppealAssessmentGround::FINDINGS))];
            $messages["findings.$groundId.court_finding.required"] = 'Choose a finding for ground ' . ($i + 1) . '.';
        }
        $data = $request->validate($rules, $messages);

        DB::transaction(function () use ($assessment, $data, $groundIds) {
            $assessment->update(['updated_by' => auth()->id()]);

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
            ->with('status', 'Findings saved.');
    }

    private function whyNoFindings(AppealAssessment $assessment): string
    {
        return $assessment->case?->status === 'closed'
            ? 'This case is closed, so its findings can no longer be changed.'
            : 'Record the result on the appeal first. The findings on each ground come after the court has decided.';
    }

    /**
     * Download an attached judgment/transcript. Files live on the private
     * local disk, so this route is the only way to reach them.
     */
    public function download($id, string $document)
    {
        abort_unless(auth()->user()->hasAnyRole(['user', 'dpp', 'ag', 'super_admin']) || auth()->user()->can('Allocate:Case'), 403);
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

    private function authorizeLawyer(CourtCase $courtCase, bool $requireActionable = true): void
    {
        $user = auth()->user();
        abort_unless($user->hasAnyRole(['user', 'dpp', 'super_admin']), 403);
        abort_unless($courtCase->case, 404, 'The criminal case for this court case no longer exists.');

        $this->assertCanActOnCase($courtCase->case, $user);

        if ($requireActionable) {
            $this->assertCaseIsActionable($courtCase->case);
        }
    }

    private function userCanActAsLawyer(AppealAssessment $assessment): bool
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['dpp', 'super_admin'])) {
            return true;
        }

        return $user->hasRole('user')
            && (int) ($assessment->case->lawyer_id ?? $assessment->lawyer_id) === (int) $user->id;
    }

}

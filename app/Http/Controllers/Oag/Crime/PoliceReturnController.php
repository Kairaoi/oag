<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CaseReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\PoliceReturn;
use App\Repositories\Oag\Crime\AgReviewRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Procedure steps 11-12: once the AG approves returning a file to the Police
 * (further investigation, closure, or for the Police to prosecute in the
 * Magistrate's Court), the Registry records the return and hands the file
 * back. Step 15(1): a won case's file is returned the same way after
 * judgment. "The registry must record all the criminal case files returned."
 */
class PoliceReturnController extends Controller
{
    use AuthorizesCriminalCase;

    public function __construct(private AgReviewRepository $agReviewRepository)
    {
    }

    public function index()
    {
        $user = auth()->user();
        $rows = $this->visibleCaseRecords(PoliceReturn::with(['case', 'returnedBy']))
            ->orderByDesc('date_returned')->orderByDesc('id')->get()
            ->map(fn (PoliceReturn $return) => (object) [
                'return' => $return,
                'place' => match (true) {
                    $return->isAwaitingPolice() => 'waiting',
                    $return->received_back_at !== null => 'back',
                    default => 'closed',
                },
                'days' => $return->isAwaitingPolice() ? $this->daysSince($return->date_returned) : null,
                'can_add_officer' => ! $return->received_by && $return->canBeRecordedBy($user),
            ]);

        return view('oag.crime.police_returns.index', compact('rows'));
    }

    public function create($caseId)
    {
        abort_unless(auth()->user()->canAny(PoliceReturn::PERMISSIONS), 403);

        $case = CriminalCase::find($caseId);
        abort_if(!$case, 404);
        $source = $this->assertReadyForReturn($case);

        $case->load(['accused', 'lawyer', 'island']);
        $caseReview = CaseReview::where('case_id', $case->id)->first();

        return view('oag.crime.police_returns.create', compact('case', 'caseReview') + $source
            + ['judgment' => $source['courtCase'] ? $this->judgmentStillAppealable($case) : null]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->canAny(PoliceReturn::PERMISSIONS), 403);

        $validated = $request->validate([
            'case_id' => 'required|exists:cases,id',
            'date_returned' => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            'received_by' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:5000',
        ]);

        $case = CriminalCase::findOrFail($validated['case_id']);
        ['agReview' => $agReview, 'courtCase' => $courtCase, 'reason' => $reason] = $this->assertReadyForReturn($case);
        abort_unless(auth()->user()->can(PoliceReturn::PERMISSION_BY_REASON[$reason] ?? 'RecordClosure:Case'), 403);

        DB::transaction(function () use ($validated, $case, $agReview, $courtCase, $reason) {
            PoliceReturn::create([
                'case_id' => $case->id,
                'ag_review_id' => $agReview?->id,
                'court_case_id' => $courtCase?->id,
                'reason' => $reason,
                'date_returned' => $validated['date_returned'],
                'received_by' => $validated['received_by'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'returned_by' => auth()->id(),
                'created_by' => auth()->id(),
            ]);

            // The Police are expected to send it back, so it stays open.
            if ($reason === PoliceReturn::FURTHER_INVESTIGATION) {
                return;
            }

            // The file has left the OAG: it is closed here.
            $case->update([
                'status' => 'closed',
                'closed_at' => $validated['date_returned'],
                'closed_by' => auth()->id(),
                'closure_notes' => 'Returned to the Police: ' . (PoliceReturn::REASONS[$reason] ?? $reason) . '.',
                'updated_by' => auth()->id(),
            ]);
        });

        if ($reason !== PoliceReturn::FURTHER_INVESTIGATION) {
            // The specific closure reason (procedural error, lack of evidence,
            // etc.) comes from the lawyer's review; fall back to the return reason.
            $review = CaseReview::where('case_id', $case->id)->latest('id')->first();
            $reasonText = $review?->reasonSummary() ?? (PoliceReturn::REASONS[$reason] ?? null);
            \App\Support\AppealResult::announceClosed($case, 'The file went back to the Police and the case is closed', $reasonText);
        }

        return redirect()->route('crime.police-returns.index')
            ->with('success', 'Return to the Police recorded. ' . ($reason === PoliceReturn::FURTHER_INVESTIGATION
                ? 'The case stays open as "Waiting for Police"; record it here when the file comes back.'
                : 'The file is now closed at the OAG.'));
    }

    /**
     * The Police have finished investigating and sent the file back: the
     * lawyer reviews it afresh and submits a new round to the DPP.
     */
    public function receiveBack(Request $request, $id)
    {
        abort_unless(auth()->user()->can('RecordClosure:Case'), 403);

        $return = PoliceReturn::findOrFail($id);
        abort_unless($return->isAwaitingPolice(), 403, 'This file is not waiting to come back from the Police.');

        $validated = $request->validate([
            'received_back_at' => 'required|date|after_or_equal:' . $return->date_returned->toDateString()
                . '|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            'received_back_notes' => 'nullable|string|max:5000',
        ], [], ['received_back_at' => 'date received back']);

        DB::transaction(function () use ($return, $validated) {
            $return->update($validated + ['received_back_by' => auth()->id(), 'updated_by' => auth()->id()]);

            // That approval is used up, which unlocks the lawyer's review.
            AgReview::whereKey($return->ag_review_id)->update(['status' => AgReview::STATUS_INVESTIGATED]);
            CaseReview::where('case_id', $return->case_id)->update([
                'evidence_status' => 'pending_review',
                'recommendation' => null,
                'reason_for_closure_id' => null,
                'closure_decision' => null,
                'date_file_closed' => null,
                'review_date' => $validated['received_back_at'],
            ]);

            // Files returned before they were kept open were closed: reopen.
            CriminalCase::findOrFail($return->case_id)->update([
                'status' => 'accepted', 'closed_at' => null, 'closed_by' => null, 'closure_notes' => null,
                'updated_by' => auth()->id(),
            ]);
        });

        return redirect()->route('crime.police-returns.show', $return->id)
            ->with('success', 'Recorded. The case is back with the lawyer for a new case review.');
    }

    /** Adds the Police officer's name when it was left blank; a recorded name is not changed. */
    public function receivedBy(Request $request, $id)
    {
        $return = PoliceReturn::findOrFail($id);
        abort_unless($return->canBeRecordedBy(auth()->user()), 403);
        abort_if((bool) $return->received_by, 403, 'The officer who received this file is already recorded.');

        $validated = $request->validate(['received_by' => 'required|string|max:255'], [
            'received_by.required' => "Enter the Police officer's name.",
        ]);
        $return->update($validated + ['updated_by' => auth()->id()]);

        return redirect()->route('crime.police-returns.show', $return->id)->with('success', "Officer's name saved.");
    }

    public function show($id)
    {
        $return = PoliceReturn::with(['case.lawyer', 'case.accused', 'case.island', 'agReview', 'courtCase', 'returnedBy', 'receivedBackBy'])->find($id);
        abort_if(!$return, 404);
        $this->assertCanViewCaseRecord($return->case);

        // Once the file is back the review starts afresh, so its reason is no
        // longer the reason for this return.
        $caseReview = $return->received_back_at ? null : CaseReview::where('case_id', $return->case_id)->first();

        return view('oag.crime.police_returns.show', ['policeReturn' => $return, 'caseReview' => $caseReview]);
    }

    /**
     * Either the AG approved a non-prosecution recommendation (steps 11-12)
     * or the case was won and nothing is still running (step 15(1)); not yet
     * recorded. Returns ['agReview', 'courtCase', 'reason'].
     */
    private function assertReadyForReturn(CriminalCase $case): array
    {
        abort_if(
            PoliceReturn::where('case_id', $case->id)->whereNull('received_back_at')->exists(),
            403,
            'The return of this file to the Police has already been recorded.'
        );

        $agReview = $this->agReviewRepository->getLatestForCase($case->id);
        if ($agReview && $agReview->stage() === AgReview::STATUS_APPROVED && !$agReview->isProsecution()) {
            return ['agReview' => $agReview, 'courtCase' => null, 'reason' => $agReview->recommendationKey()];
        }

        $courtCase = $this->wonCourtCaseReadyForReturn($case);
        abort_unless(
            $courtCase,
            403,
            'This file is not ready to return to the Police: the AG has not approved a return, '
                . 'and there is no won judgment with everything else finished.'
        );

        return ['agReview' => null, 'courtCase' => $courtCase, 'reason' => 'judgment_won'];
    }
}

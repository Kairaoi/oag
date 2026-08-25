<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\UserRepository;
use App\Repositories\Oag\Crime\ReasonsForClosureRepository;
use App\Repositories\Oag\Crime\OffenceRepository;
use App\Repositories\Oag\Crime\OffenceCategoryRepository;
use App\Repositories\Oag\Crime\CaseReallocationRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use DataTables;
use Illuminate\Support\Facades\Log;

class CaseReviewController extends Controller
{
    use AuthorizesCriminalCase;

    protected $caseReviewRepository;
    protected $criminalCaseRepository;
    protected $userRepository;
    protected $reasonsForClosureRepository;
    protected $offenceRepository;
    protected $offenceCategoryRepository;
    protected $caseReallocationRepository;

    public function __construct(
        CaseReviewRepository $caseReviewRepository,
        CriminalCaseRepository $criminalCaseRepository,
        UserRepository $userRepository,
        ReasonsForClosureRepository $reasonsForClosureRepository,
        OffenceRepository $offenceRepository,
        OffenceCategoryRepository $offenceCategoryRepository,
        CaseReallocationRepository $caseReallocationRepository
    ) {
        $this->caseReviewRepository = $caseReviewRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->userRepository = $userRepository;
        $this->reasonsForClosureRepository = $reasonsForClosureRepository;
        $this->offenceRepository = $offenceRepository;
        $this->offenceCategoryRepository = $offenceCategoryRepository;
        $this->caseReallocationRepository = $caseReallocationRepository;
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->caseReviewRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    public function index()
    {
        return view('oag.crime.case_reviews.index');
    }

    public function create($id)
    {
        abort_unless(auth()->user()->hasRole('user'), 403);

        $case = $this->criminalCaseRepository->getById($id);
        abort_if(!$case, 404);
        $this->assertCanActOnCase($case, auth()->user());
        abort_unless($case->status === 'accepted', 403, 'This case must be accepted before it can be reviewed.');

        // case_reviews.case_id is unique — a case only ever has one review
        // row, updated over time (e.g. after "returned to police" reopens
        // the case for re-review). If one already exists, edit it instead of
        // landing on the create form, which would violate that constraint.
        $existingReview = $this->caseReviewRepository->getReviewsByCaseId($id)->first();
        if ($existingReview) {
            return redirect()->route('crime.CaseReview.edit', $existingReview->id);
        }

        $reasonsForClosure = $this->reasonsForClosureRepository->pluck();
        $councils = $this->userRepository->pluck();
        $offences = $this->offenceRepository->pluck2();
        $categories = $this->offenceCategoryRepository->pluck();
        $offenceCategoryMap = $this->offenceRepository->categoryMap();

        return view('oag.crime.case_reviews.create')
            ->with('case', $case)
            ->with('reasonsForClosure', $reasonsForClosure)
            ->with('offences', $offences)
            ->with('categories', $categories)
            ->with('offenceCategoryMap', $offenceCategoryMap)
            ->with('councils', $councils);
    }

    public function store(\App\Http\Requests\Oag\Crime\CaseReviewStoreRequest $request)
    {
        // Retrieve the case ID from the request
        $caseId = $request->input('case_id');
        $case = $this->criminalCaseRepository->getById($caseId);
        abort_if(!$case, 404);

        // Defensive duplicate: case_reviews.case_id is unique, so a second
        // insert for the same case (e.g. a stale create form still open in
        // another tab) would otherwise fail with a raw SQL constraint error.
        $existingReview = $this->caseReviewRepository->getReviewsByCaseId($caseId)->first();
        if ($existingReview) {
            return redirect()->route('crime.CaseReview.edit', $existingReview->id)
                ->with('error', 'This case already has a review — please edit it instead.');
        }

        Log::info("Full request:", $request->all());

        $data = $request->validated();
        $data['created_by'] = auth()->id();

        // date_file_closed is no longer stamped here — under the new
        // workflow, submitting an "insufficient evidence" brief is only a
        // recommendation. The case doesn't actually close until the AG
        // approves it and Registry records the closure (see returnToPolice()).

        // Create the case review
        $caseReview = $this->caseReviewRepository->create($data);
        Log::info('Created Case Review:', ['caseReview' => $caseReview]);

        $this->notifyDppBriefSubmitted($case, $caseReview);

        try {
            // Update case status
            $this->handleCaseStatusUpdate($data);
    
            // Handle offence syncing only for sufficient evidence
            if ($request->evidence_status === 'sufficient_evidence') {
                $case = $this->criminalCaseRepository->getById($request->case_id);

                if ($case) {
                    $syncData = $this->buildOffenceSyncData($request->input('offences', []));
                    $case->offences()->syncWithoutDetaching($syncData);
                    Log::info("Linked offences to case ID {$request->case_id}", ['syncData' => $syncData]);
                } else {
                    Log::warning("Case not found: {$request->case_id}");
                }
            }
    
            return redirect()->route('crime.criminalCase.index')
                ->with('caseid', $caseId)
                ->with('success', 'Case review created successfully.');
    
        } catch (\Exception $e) {
            Log::error("Error processing case review: " . $e->getMessage());
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'There was an error processing your request: ' . $e->getMessage());
        }
    }
    

    
    /**
     * Submitting a brief & charge — whatever its classification (sufficient
     * evidence, insufficient evidence, or triable in Magistrate's Court) —
     * no longer decides the case's fate on its own. DPP must finalize it,
     * then (for insufficient evidence / Magistrate's Court) the AG must
     * approve the lawyer's recommendation, before anything closes or
     * returns to Police (see returnToPolice()). The case simply stays
     * 'accepted' — actionable — through all of that.
     */
    private function handleCaseStatusUpdate(array $data)
    {
        if (!in_array($data['evidence_status'], ['sufficient_evidence', 'insufficient_evidence', 'triable_magistrates_court', 'returned_to_police'], true)) {
            Log::warning("Unknown Evidence Status: '{$data['evidence_status']}' provided for Case ID {$data['case_id']}. No status update performed.");
            return;
        }

        $this->criminalCaseRepository->update($data['case_id'], [
            'status' => 'accepted',
            'updated_by' => auth()->id(),
        ]);

        Log::info("Case ID {$data['case_id']} brief submitted as '{$data['evidence_status']}' — case remains 'accepted' pending DPP/AG review.");
    }

    /**
     * Tells the DPP who allocated this case that the lawyer has (re)submitted
     * a brief & charge and it's now waiting in their review queue.
     */
    private function notifyDppBriefSubmitted($case, \App\Models\OAG\Crime\CaseReview $review): void
    {
        $dpp = $case->allocatedBy;

        if (!$dpp) {
            return;
        }

        try {
            $dpp->notify(new \App\Notifications\BriefSubmittedForDppReview($review));
        } catch (\Throwable $e) {
            Log::warning('Brief-submitted-for-DPP-review notification failed', [
                'recipient_id' => $dpp->id,
                'case_id' => $case->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Turn the "Offences Charged" rows (free-text offence name + category +
     * domestic violence checkbox) into case_offence pivot sync data. Each
     * typed name is resolved to a catalog offences row (created if it's
     * genuinely new) so the rest of the app — DataTables, the Case Proof
     * timeline, AG review context — can keep joining case_offence to
     * offences the way it already does.
     */
    private function buildOffenceSyncData(array $rows): array
    {
        $syncData = [];

        foreach ($rows as $row) {
            $offenceName = trim($row['offence_name'] ?? '');
            $categoryId = $row['category_id'] ?? null;

            if ($offenceName === '' || !$categoryId) {
                continue;
            }

            $offence = $this->offenceRepository->findOrCreateByName($offenceName, (int) $categoryId, auth()->id());

            $syncData[$offence->id] = [
                'category_id' => $categoryId,
                'is_domestic_violence' => !empty($row['domestic_violence']),
                // The charge document's per-count "Statement of Offence"
                // ("... contrary to [statute_reference]") and "Particular
                // of Offence" narrative.
                'statute_reference' => trim($row['statute_reference'] ?? '') ?: null,
                'particulars' => trim($row['particulars'] ?? '') ?: null,
            ];
        }

        return $syncData;
    }

    public function show($id)
    {
        $caseReview = $this->caseReviewRepository->getById($id);

        if (!$caseReview) {
            return response()->json(['message' => 'Case review not found'], Response::HTTP_NOT_FOUND);
        }

        return view('oag.crime.case_reviews.show')->with('caseReview', $caseReview);
    }

    public function edit($id)
    {
        // $id is the case_review's own primary key (this is a resource route),
        // so the case must be looked up via the review's case_id, not $id itself.
        $review = $this->caseReviewRepository->getById($id);
        $case = $review ? $this->criminalCaseRepository->getById($review->case_id) : null;
        abort_if(!$case, 404);

        // This form serves two different actors via its action_type dropdown:
        // the case's own lawyer editing/resubmitting the brief, or DPP
        // reallocating it (see update()'s matching split) — was previously
        // reachable by any authenticated user regardless of either.
        $user = auth()->user();
        if (!$user->hasRole('super_admin') && !$user->can('Reallocate:Case')) {
            $this->assertCanActOnCase($case, $user);
        }

        $case->load('offences');

        $reasonsForClosure = $this->reasonsForClosureRepository->pluck();
        $councils = $this->userRepository->pluck();
        $offences = $this->offenceRepository->pluck2();
        $categories = $this->offenceCategoryRepository->pluck();
        $offenceCategoryMap = $this->offenceRepository->categoryMap();

        return view('oag.crime.case_reviews.edit')
        ->with('case', $case)
        ->with('caseReview', $review) // <- changed here
        ->with('reasonsForClosure', $reasonsForClosure)
        ->with('offences', $offences)
        ->with('categories', $categories)
        ->with('offenceCategoryMap', $offenceCategoryMap)
        ->with('councils', $councils);
    
    }
    

    public function update(\App\Http\Requests\Oag\Crime\CaseReviewUpdateRequest $request, $id)
    {
        Log::info('CaseReview update request received', [
            'review_id' => $id,
            'user_id' => auth()->id(),
            'roles' => auth()->user()->roles->pluck('name'),
            'request' => $request->except(['_token']),
        ]);

        $validated = $request->validated();
        $actionType = $validated['action_type'] ?? 'review';

        // Reallocation is a DPP action, already permission-checked by
        // CaseReviewUpdateRequest (no per-case ownership restriction for
        // DPP). Every other action_type edits the brief itself, which — like
        // create() — only the case's own allocated lawyer (or super_admin)
        // may do; this was previously unchecked, letting any authenticated
        // user rewrite any case's evidence status/offences/closure via a
        // guessed review id.
        if ($actionType !== 'reallocate') {
            $case = $this->criminalCaseRepository->getById($validated['case_id']);
            abort_if(!$case, 404);
            $this->assertCanActOnCase($case, auth()->user());
        }

        // action_type and reallocation_reason are form-only concepts with no
        // matching column on case_reviews (only new_lawyer_id is a real
        // column there) — only real columns are passed through so mass
        // assignment doesn't throw "unknown column".
        $data = [
            'case_id' => $validated['case_id'],
            'evidence_status' => $validated['evidence_status'],
            'review_date' => $validated['review_date'],
            'reason_for_closure_id' => $validated['reason_for_closure_id'] ?? null,
            'closure_decision' => $validated['evidence_status'] === 'insufficient_evidence'
                ? ($validated['closure_decision'] ?? null)
                : null,
            // date_file_closed is no longer stamped here — closure only
            // happens once the AG approves the recommendation and Registry
            // records it (see returnToPolice()).
            'updated_by' => auth()->id(),
        ];

        if ($actionType === 'reallocate') {
            $data['new_lawyer_id'] = $validated['new_lawyer_id'];
        }

        $currentReview = $this->caseReviewRepository->getById($id);

        // A lawyer revising a brief DPP returned for revision puts it back
        // in DPP's queue — "resubmit" in the DPP finalize loop.
        $isResubmission = $currentReview && $currentReview->dpp_status === 'returned_for_revision' && $actionType === 'review';
        if ($isResubmission) {
            $data['dpp_status'] = 'pending';
        }

        $newStatus = $data['evidence_status'];
        $updated = $this->caseReviewRepository->update($id, $data);

        if (!$updated) {
            return response()->json(['message' => 'Case review not found or failed to update'], Response::HTTP_NOT_FOUND);
        }

        if ($isResubmission) {
            $case = $this->criminalCaseRepository->getById($data['case_id']);
            if ($case) {
                $this->notifyDppBriefSubmitted($case, $updated);
            }
        }

        // Offences are recorded against the case (not the individual review),
        // so a case can accumulate multiple charged offences across reviews.
        // sync() (not syncWithoutDetaching) here so unchecking/removing a row
        // in the edit form actually detaches it, reflecting the full current
        // state of what's charged rather than only ever adding.
        if ($newStatus === 'sufficient_evidence') {
            $case = $this->criminalCaseRepository->getById($data['case_id']);
            if ($case) {
                $syncData = $this->buildOffenceSyncData($request->input('offences', []));
                $case->offences()->sync($syncData);
                Log::info("Synced offences for case ID {$data['case_id']}", ['syncData' => $syncData]);
            }
        }

        // Whatever the classification (sufficient evidence, insufficient
        // evidence, or triable in Magistrate's Court), the case stays
        // 'accepted' pending DPP/AG review — see handleCaseStatusUpdate()'s
        // docblock. This only needs to run when the classification actually
        // changed and the case isn't already 'accepted' (e.g. reopening a
        // case that a stale AG/registry decision had previously closed).
        if ($currentReview && $currentReview->evidence_status !== $newStatus) {
            $case = $this->criminalCaseRepository->getById($data['case_id']);
            if ($case && $case->status !== 'accepted') {
                $this->criminalCaseRepository->update($data['case_id'], [
                    'status' => 'accepted',
                    'updated_by' => auth()->id(),
                ]);
            }
        }

        if ($actionType === 'reallocate') {
            $case = $this->criminalCaseRepository->getById($validated['case_id']);
            abort_if(!$case, 404);

            Log::info('CaseReview reallocation starting', [
                'review_id' => $id,
                'case_id' => $case->id,
                'from_lawyer_id' => $case->lawyer_id,
                'to_lawyer_id' => $validated['new_lawyer_id'],
                'reallocation_reason' => $validated['reallocation_reason'],
            ]);

            $reallocation = $this->caseReallocationRepository->create([
                'case_id' => $case->id,
                'from_lawyer_id' => $case->lawyer_id,
                'to_lawyer_id' => $validated['new_lawyer_id'],
                'reallocation_reason' => $validated['reallocation_reason'],
                'reallocation_date' => now()->format('Y-m-d'),
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            Log::info('CaseReview reallocation record created', ['case_reallocation_id' => $reallocation->id ?? null]);

            $this->criminalCaseRepository->update($case->id, [
                'lawyer_id' => $validated['new_lawyer_id'],
                'status' => 'reallocated',
                'updated_by' => auth()->id(),
            ]);

            Log::info("Case {$case->id} reallocated via case review edit", [
                'from_lawyer_id' => $case->lawyer_id,
                'to_lawyer_id' => $validated['new_lawyer_id'],
            ]);

            return redirect()->route('crime.CaseReview.index')->with('success', 'Case review updated and case reallocated successfully.');
        }

        return redirect()->route('crime.CaseReview.index')->with('success', 'Case review updated successfully.');
    }

    public function destroy($id)
    {
        // Deleting a review isn't part of any documented workflow role — it
        // was previously reachable by any authenticated user, permission or
        // not. Restricted to super_admin, the only role with no per-case
        // ownership restriction and full permission grant.
        abort_unless(auth()->user()->hasRole('super_admin'), 403);

        $deleted = $this->caseReviewRepository->deleteById($id);

        if (!$deleted) {
            return response()->json(['message' => 'Case review not found or failed to delete'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['message' => 'Case review deleted successfully']);
    }

    /**
     * DPP's "brief & charge finalized?" gate — finalizing lets the case
     * proceed to AG submission; returning it for revision sends it back to
     * the lawyer (see update()'s dpp_status reset on resubmission).
     */
    public function dppFinalizeForm($id)
    {
        abort_unless(auth()->user()->can('Review:Case'), 403);

        $review = $this->caseReviewRepository->getById($id);
        abort_if(!$review, 404);

        $case = $this->criminalCaseRepository->getById($review->case_id);
        $case?->load(['lawyer', 'island', 'accused', 'victims', 'offences']);

        return view('oag.crime.case_reviews.dpp_finalize', compact('review', 'case'));
    }

    public function dppFinalize(\App\Http\Requests\Oag\Crime\CaseReviewDppFinalizeRequest $request, $id)
    {
        $review = $this->caseReviewRepository->getById($id);
        abort_if(!$review, 404);

        $this->caseReviewRepository->update($id, [
            'dpp_status' => $request->validated('decision'),
            'dpp_comments' => $request->validated('dpp_comments'),
            'dpp_reviewed_by' => auth()->id(),
            'dpp_reviewed_at' => now(),
        ]);

        $message = $request->validated('decision') === 'finalized'
            ? 'Brief & charge finalized — ready for AG submission.'
            : 'Brief & charge returned to the lawyer for revision.';

        return redirect()->route('crime.criminalCase.index')->with('success', $message);
    }

    /**
     * The shared "record and return the file to Police" ending for both the
     * insufficient-evidence (Registry) and Magistrate's Court (Law Clerk)
     * tracks — see CaseReviewReturnToPoliceRequest for which role applies.
     * Only insufficient-evidence actually closes the original case; a
     * Magistrate's Court referral hands prosecution to Police but the OAG
     * case record itself isn't a "closure" the same way.
     */
    public function returnToPolice(\App\Http\Requests\Oag\Crime\CaseReviewReturnToPoliceRequest $request, $id)
    {
        $review = $this->caseReviewRepository->getById($id);
        abort_if(!$review, 404);

        $updateData = [
            'registry_recorded_at' => now(),
            'registry_recorded_by' => auth()->id(),
            'returned_to_police_at' => now()->format('Y-m-d'),
            'returned_to_police_by' => auth()->id(),
        ];

        if ($review->evidence_status === 'insufficient_evidence') {
            $updateData['date_file_closed'] = now()->format('Y-m-d');
        }

        $this->caseReviewRepository->update($id, $updateData);

        if ($review->evidence_status === 'insufficient_evidence') {
            $this->criminalCaseRepository->update($review->case_id, [
                'status' => 'closed',
                'updated_by' => auth()->id(),
            ]);
        }

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'Case recorded and returned to Police.');
    }
}
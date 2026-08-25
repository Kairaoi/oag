<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\AgReviewRepository;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Http\Request;
use DataTables;

class AgReviewController extends Controller
{
    use AuthorizesCriminalCase;

    protected $agReviewRepository;
    protected $caseReviewRepository;
    protected $criminalCaseRepository;

    public function __construct(
        AgReviewRepository $agReviewRepository,
        CaseReviewRepository $caseReviewRepository,
        CriminalCaseRepository $criminalCaseRepository
    ) {
        $this->agReviewRepository = $agReviewRepository;
        $this->caseReviewRepository = $caseReviewRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
    }

    public function index()
    {
        return view('oag.crime.ag_reviews.index');
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->agReviewRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    /**
     * A case is only ready for AG submission once its brief & charge has
     * been classified (any of the 3 tracks) and finalized by DPP — mirrors
     * the "Case Review" gate on Court Case, extended for the DPP gate.
     */
    private function assertReadyForAgReview($case): void
    {
        $review = $this->caseReviewRepository->getReviewsByCaseId($case->id)->first();
        abort_unless(
            $review && in_array($review->evidence_status, ['sufficient_evidence', 'insufficient_evidence', 'triable_magistrates_court'], true),
            403,
            'This case must have a classified brief & charge before it can be submitted to the AG.'
        );

        $this->assertBriefIsFinalized($review);

        abort_if(
            $this->agReviewRepository->hasActiveSubmission($case->id),
            403,
            'This case already has an AG review pending or approved.'
        );
    }

    public function create($id)
    {
        abort_unless(auth()->user()->can('Review:Case'), 403);

        $case = $this->criminalCaseRepository->getById($id);
        abort_if(!$case, 404);
        $this->assertCaseIsActionable($case);
        $this->assertReadyForAgReview($case);

        return view('oag.crime.ag_reviews.create', compact('case'));
    }

    public function store(\App\Http\Requests\Oag\Crime\AgReviewStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        $data = $request->validated();

        $data['submitted_by'] = auth()->id();
        $data['ag_decision'] = 'pending';
        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;

        $this->agReviewRepository->create($data);

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'Case submitted to the AG for review.');
    }

    public function show($id)
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);

        return view('oag.crime.ag_reviews.show', compact('agReview'));
    }

    public function edit($id)
    {
        abort_unless(auth()->user()->can('DecideAgReview:Case'), 403);

        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);

        // The AG previously only saw the case name and submission date —
        // nothing about the actual legal work — so there was no way to
        // evaluate the case without leaving the page. Load everything
        // needed to make the approve/reject call here instead.
        $agReview->load(['case.accused', 'case.victims', 'case.offences', 'case.island', 'case.lawyer']);

        $caseReview = $this->caseReviewRepository->getReviewsByCaseId($agReview->case_id)->first();

        // If this is a resubmission after a rejection, show that history so
        // the AG can check whether their earlier concerns were addressed.
        $priorSubmissions = $this->agReviewRepository->getPriorSubmissions($agReview->case_id, $agReview->id);

        return view('oag.crime.ag_reviews.edit', compact('agReview', 'caseReview', 'priorSubmissions'));
    }

    public function update(\App\Http\Requests\Oag\Crime\AgReviewUpdateRequest $request, $id)
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);

        $data = $request->validated();

        $data['updated_by'] = auth()->id();

        $this->agReviewRepository->update($id, $data);

        // A rejection ("AG has comments") is not a dead end — the case
        // stays 'accepted' and the brief goes back through DPP (who relays
        // it to the lawyer, or re-finalizes and resubmits directly) rather
        // than back to the lawyer immediately. Approval needs no
        // case-status change here; Court Filing reads the latest approved
        // decision.
        if ($data['ag_decision'] === 'rejected') {
            $review = $this->caseReviewRepository->getReviewsByCaseId($agReview->case_id)->first();

            if ($review) {
                $reviewUpdate = ['dpp_status' => 'pending'];

                // The AG disapproving an insufficient-evidence closure
                // recommendation redirects the case into the sufficient
                // evidence / prosecution track, rather than being its own
                // dead end.
                if ($review->evidence_status === 'insufficient_evidence') {
                    $reviewUpdate['evidence_status'] = 'sufficient_evidence';
                }

                $this->caseReviewRepository->update($review->id, $reviewUpdate);
            }
        }

        return redirect()->route('crime.ag-reviews.index')
            ->with('success', 'AG decision recorded.');
    }

    public function destroy($id)
    {
        // Deleting an AG decision isn't part of any documented workflow
        // role — it was previously reachable by any authenticated user,
        // permission or not. Restricted to super_admin, matching
        // CaseReviewController::destroy().
        abort_unless(auth()->user()->hasRole('super_admin'), 403);

        $deleted = $this->agReviewRepository->deleteById($id);

        if (!$deleted) {
            return redirect()->route('crime.ag-reviews.index')
                ->with('error', 'AG review not found or could not be deleted.');
        }

        return redirect()->route('crime.ag-reviews.index')
            ->with('success', 'AG review deleted successfully.');
    }
}

<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Repositories\Oag\Crime\AppealGroundsReviewRepository;
use App\Repositories\Oag\Crime\CourtCaseRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Http\Request;
use DataTables;

class AppealGroundsReviewController extends Controller
{
    protected $appealGroundsReviewRepository;
    protected $courtCaseRepository;
    protected $criminalCaseRepository;

    public function __construct(
        AppealGroundsReviewRepository $appealGroundsReviewRepository,
        CourtCaseRepository $courtCaseRepository,
        CriminalCaseRepository $criminalCaseRepository
    ) {
        $this->appealGroundsReviewRepository = $appealGroundsReviewRepository;
        $this->courtCaseRepository = $courtCaseRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
    }

    public function index()
    {
        return view('oag.crime.appeal_grounds_reviews.index');
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->appealGroundsReviewRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    public function create($courtCaseId)
    {
        abort_unless(auth()->user()->can('DecideAppealGrounds:Case'), 403);

        $courtCase = $this->courtCaseRepository->getById($courtCaseId);
        abort_if(!$courtCase, 404);

        abort_unless(
            $courtCase->court_outcome === 'lose' && $courtCase->judgment_delivered_date,
            403,
            'A grounds-for-appeal review only applies to a lost, judged court case.'
        );

        abort_if(
            $this->appealGroundsReviewRepository->hasSubmission($courtCase->id),
            403,
            'This court case already has a grounds-for-appeal decision on record.'
        );

        $case = $this->criminalCaseRepository->getById($courtCase->case_id);

        return view('oag.crime.appeal_grounds_reviews.create', compact('courtCase', 'case'));
    }

    public function store(\App\Http\Requests\Oag\Crime\AppealGroundsReviewStoreRequest $request)
    {
        $courtCase = $this->courtCaseRepository->getById($request->input('court_case_id'));
        abort_if(!$courtCase, 404);

        $data = $request->validated();
        $data['case_id'] = $courtCase->case_id;
        $data['submitted_by'] = auth()->id();
        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;

        $this->appealGroundsReviewRepository->create($data);

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'Grounds-for-appeal decision recorded.');
    }

    public function show($id)
    {
        $review = $this->appealGroundsReviewRepository->getById($id);
        abort_if(!$review, 404);

        return view('oag.crime.appeal_grounds_reviews.show', compact('review'));
    }
}

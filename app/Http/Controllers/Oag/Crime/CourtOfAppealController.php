<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use Illuminate\Http\Request;
use App\Repositories\Oag\Crime\CourtOfAppealRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\UserRepository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class CourtOfAppealController extends Controller
{
    use AuthorizesCriminalCase;

    protected $courtOfAppealRepository;
    protected $criminalCaseRepository;
    protected $userRepository;

    public function __construct(
        CourtOfAppealRepository $courtOfAppealRepository,
        CriminalCaseRepository $criminalCaseRepository,
        UserRepository $userRepository
    ) {
        $this->courtOfAppealRepository = $courtOfAppealRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->userRepository = $userRepository;
    }

    public function index()
    {
        $appeals = $this->courtOfAppealRepository->all();
        // dd($appeals);
        return view('oag.crime.court_of_appeals.index', compact('appeals'));
    }

    public function create($caseId = null)
    {
        abort_unless(auth()->user()->can('RecordCourtOfAppeal:Case'), 403);

        $case = null;
        $priorAppeal = null;
        $courtCase = null;
        if ($caseId) {
            $case = $this->criminalCaseRepository->getById($caseId);

            if (!$case) {
                return redirect()->route('crime.criminalCase.index')->with('error', 'Criminal Case not found.');
            }

            $this->assertCaseIsActionable($case);
            $case->loadMissing(['accused', 'lawyer']);
            // What is being taken to the Court of Appeal: the latest appeal
            // decision, or else the court's judgment.
            $priorAppeal = \App\Models\OAG\Crime\AppealDetail::where('case_id', $case->id)->orderByDesc('id')->first();
            $courtCase = \App\Models\OAG\Crime\CourtCase::where('case_id', $case->id)
                ->orderByDesc('judgment_delivered_date')->orderByDesc('id')->first();
        }

        $cases = $this->criminalCaseRepository->pluck();
        return view('oag.crime.court_of_appeals.create', compact('cases', 'caseId', 'case', 'priorAppeal', 'courtCase'));
    }

    public function store(\App\Http\Requests\Oag\Crime\CourtOfAppealStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        \Log::info('Court of Appeal create request:', $request->all());

        $validated = $request->validated();

        $validated['created_by'] = Auth::id();
        $validated['updated_by'] = Auth::id();

        try {
            $appeal = $this->courtOfAppealRepository->create($validated);
            Log::info('Court of Appeal created:', $appeal->toArray());

            return redirect()->route('crime.courtOfAppeal.show', $appeal->id)->with('success', 'Court of Appeal case recorded.');
        } catch (\Exception $e) {
            Log::error('Error creating court of appeal: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Failed to create court of appeal record.');
        }
    }

    public function show($id)
    {
        $appeal = $this->courtOfAppealRepository->getByIdWithCaseName($id);
        abort_if(!$appeal, 404);

        return view('oag.crime.court_of_appeals.show', compact('appeal'));
    }

    public function edit($id)
    {
        $appeal = $this->courtOfAppealRepository->getById($id);
        abort_if(!$appeal, 404);
        $cases = $this->criminalCaseRepository->pluck();

        return view('oag.crime.court_of_appeals.edit', compact('appeal', 'cases'));
    }

    public function update(\App\Http\Requests\Oag\Crime\CourtOfAppealUpdateRequest $request, $id)
    {
        $validated = $request->validated();

        $validated['updated_by'] = Auth::id();

        try {
            $this->courtOfAppealRepository->update($id, $validated);
            return redirect()->route('crime.courtOfAppeal.index')->with('success', 'Court of Appeal record updated.');
        } catch (\Exception $e) {
            Log::error('Error updating court of appeal: ' . $e->getMessage());
            return back()->with('error', 'Failed to update record.');
        }
    }

    public function destroy($id)
    {
        try {
            $this->courtOfAppealRepository->deleteById($id);
            return response()->json(['message' => 'Record deleted successfully.']);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to delete record.'], 500);
        }
    }
}

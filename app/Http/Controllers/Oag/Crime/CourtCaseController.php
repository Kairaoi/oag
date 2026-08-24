<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CourtCaseRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use App\Repositories\Oag\Crime\UserRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use DataTables;

class CourtCaseController extends Controller
{
    use AuthorizesCriminalCase;

    protected $courtCaseRepository;
    protected $criminalCaseRepository;
    protected $userRepository;
    protected $registryDispatchRepository;

    public function __construct(
        CourtCaseRepository $courtCaseRepository,
        CriminalCaseRepository $criminalCaseRepository,
        UserRepository $userRepository,
        RegistryDispatchRepository $registryDispatchRepository
    ) {
        $this->courtCaseRepository = $courtCaseRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->userRepository = $userRepository;
        $this->registryDispatchRepository = $registryDispatchRepository;
    }

    public function index()
    {
        return view('oag.court_cases.index');
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->courtCaseRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    public function create($id)
    {
        abort_unless(auth()->user()->can('RecordCourtCase:Case'), 403);

        $case = $this->criminalCaseRepository->getById($id);
        abort_if(!$case, 404);
        $this->assertCaseIsDispatched($case);

        // Charge File Dated is the same date the Law Clerk filed the signed
        // charge in Court — default it from that record instead of asking
        // the lawyer to re-enter a fact already on file.
        $dispatch = $this->registryDispatchRepository->getByCaseId($case->id)->first();
        $chargeFileDated = $dispatch?->date_dispatched;

        return view('oag.court_cases.create', compact('case', 'chargeFileDated'));
    }

    public function store(\App\Http\Requests\Oag\Crime\CourtCaseStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        $data = $request->validated();

        // charge_file_dated is read-only on the form for a reason — it must
        // equal the date the Law Clerk actually filed the charge in Court,
        // so it's set here from that record rather than trusted from the
        // request (a readonly field is still just a client-side hint).
        $dispatch = $this->registryDispatchRepository->getByCaseId($case->id)->first();
        if ($dispatch) {
            $data['charge_file_dated'] = $dispatch->date_dispatched;
        }

        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;

        $this->courtCaseRepository->create($data);

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'Court case created successfully.');
    }

    public function show($id)
{
    // Fetch the court case by its ID
    $courtCase = $this->courtCaseRepository->getById($id);

    // Check if the court case exists
    if (!$courtCase) {
        return redirect()->route('crime.court-cases.index')
            ->with('error', 'Court case not found.');
    }

    // Return the 'show' view with the court case data
    return view('oag.court_cases.show', compact('courtCase'));
}


    public function edit($id)
    {
        $courtCase = $this->courtCaseRepository->getById($id);

        if (!$courtCase) {
            return redirect()->route('crime.court-cases.index')
                ->with('error', 'Court case not found.');
        }

        $cases = $this->criminalCaseRepository->pluck();

        return view('oag.court_cases.edit', compact('courtCase', 'cases'));
    }

    public function update(\App\Http\Requests\Oag\Crime\CourtCaseUpdateRequest $request, $id)
    {
        $courtCase = $this->courtCaseRepository->getById($id);

        $data = $request->validated();

        $data['updated_by'] = auth()->id();

        $this->courtCaseRepository->update($id, $data);

        return redirect()->route('crime.court-cases.index')
            ->with('success', 'Court case updated successfully.');
    }

    public function destroy($id)
    {
        $deleted = $this->courtCaseRepository->deleteById($id);

        if (!$deleted) {
            return redirect()->route('crime.court-cases.index')
                ->with('error', 'Court case not found or could not be deleted.');
        }

        return redirect()->route('crime.court-cases.index')
            ->with('success', 'Court case deleted successfully.');
    }

    /**
     * Law Clerk records the return of a won case's file to Police, closing
     * it out — the win-track equivalent of
     * CaseReviewController::returnToPolice() for the other two tracks.
     */
    public function returnToPolice(\App\Http\Requests\Oag\Crime\CourtCaseReturnToPoliceRequest $request, $id)
    {
        $courtCase = $this->courtCaseRepository->getById($id);
        abort_if(!$courtCase, 404);

        $this->courtCaseRepository->update($id, [
            'returned_to_police_at' => now(),
            'returned_to_police_by' => auth()->id(),
        ]);

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'Case file returned to Police — case closed.');
    }
}

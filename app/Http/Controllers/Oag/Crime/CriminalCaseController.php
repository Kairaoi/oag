<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\AccusedRepository;
use App\Repositories\Oag\Crime\IslandRepository;
use App\Repositories\Oag\Crime\UserRepository;
use App\Repositories\Oag\Crime\ReasonsForClosureRepository;
use App\Repositories\Oag\Crime\OffenceRepository;
use App\Repositories\Oag\Crime\OffenceCategoryRepository;
use App\Repositories\Oag\Crime\CourtRepository;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use App\Repositories\Oag\Crime\CourtCaseRepository;
use App\Repositories\Oag\Crime\AppealDetailRepository;
use App\Repositories\Oag\Crime\CaseReallocationRepository;
use App\Repositories\Oag\Crime\CourtOfAppealRepository;
use App\Repositories\Oag\Crime\AgReviewRepository;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

use App\Models\OAG\Crime\CaseReallocation;

use DataTables;

use Illuminate\Support\Facades\Log;

use Illuminate\Support\Facades\Auth;

use Illuminate\Support\Facades\DB;


class CriminalCaseController extends Controller
{
    use AuthorizesCriminalCase;

    protected $criminalCaseRepository;
    protected $accusedRepository; // Fixed typo: acussedRepository → accusedRepository
    protected $islandRepository;
    protected $userRepository;
    protected $reasonsForClosureRepository;
    protected $offenceRepository;
    protected $offenceCategoryRepository;
    protected $courtRepository;
    protected $caseReviewRepository;
    protected $courtCaseRepository;
    protected $appealDetailRepository;
    protected $caseReallocationRepository;
    protected $courtOfAppealRepository;
    protected $agReviewRepository;
    protected $registryDispatchRepository;

    /**
     * CriminalCaseController constructor.
     *
     * @param CriminalCaseRepository $criminalCaseRepository
     * @param AccusedRepository $accusedRepository
     * @param IslandRepository $islandRepository
     * @param UserRepository $userRepository
     * @param ReasonsForClosureRepository $reasonsForClosureRepository
     * @param OffenceRepository $offenceRepository
     * @param OffenceCategoryRepository $offenceCategoryRepository
     */
    public function __construct(CourtOfAppealRepository $courtOfAppealRepository,CaseReallocationRepository $caseReallocationRepository,AppealDetailRepository $appealDetailRepository,CourtCaseRepository $courtCaseRepository, CaseReviewRepository $caseReviewRepository,
        CriminalCaseRepository $criminalCaseRepository,
        AccusedRepository $accusedRepository,
        IslandRepository $islandRepository,
        UserRepository $userRepository,
        ReasonsForClosureRepository $reasonsForClosureRepository,
        OffenceRepository $offenceRepository,
        OffenceCategoryRepository $offenceCategoryRepository,
        CourtRepository $courtRepository,
        AgReviewRepository $agReviewRepository,
        RegistryDispatchRepository $registryDispatchRepository
    ) {
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->accusedRepository = $accusedRepository;
        $this->islandRepository = $islandRepository;
        $this->userRepository = $userRepository;
        $this->reasonsForClosureRepository = $reasonsForClosureRepository;
        $this->offenceRepository = $offenceRepository;
        $this->offenceCategoryRepository = $offenceCategoryRepository;
        $this->courtRepository = $courtRepository;
        $this->caseReviewRepository = $caseReviewRepository;
        $this->courtCaseRepository = $courtCaseRepository;
        $this->appealDetailRepository = $appealDetailRepository;
        $this->caseReallocationRepository = $caseReallocationRepository;
        $this->courtOfAppealRepository = $courtOfAppealRepository;
        $this->agReviewRepository = $agReviewRepository;
        $this->registryDispatchRepository = $registryDispatchRepository;
    }

    /**
     * Get data for DataTables.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->criminalCaseRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    /**
     * Display a listing of the criminal cases.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        return view('oag.crime.index');
    }

    /**
     * Show the form for creating a new criminal case.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        abort_unless(
            auth()->user()->can('Create:Case'),
            403,
            'Only the Registrar (law clerk) can register a case.'
        );

        $islands = $this->islandRepository->pluck();
        $lawyers = $this->userRepository->pluck();
        $reasons = $this->reasonsForClosureRepository->pluck();
    
        return view('oag.crime.create')
            ->with('islands', $islands)
            ->with('reasons', $reasons)
            ->with('lawyers', $lawyers);
    }
    
    /**
     * Show the form for creating a new accused for a specific case.
     *
     * @param int $id Criminal case ID
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function createAccused($id)
    {
        // Attempt to find the criminal case
        $criminalCase = $this->criminalCaseRepository->getById($id);
        
        // If case not found, redirect with an error
        if (!$criminalCase) {
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'Criminal Case not found');
        }
        
        $this->assertCanEditPeopleOn($criminalCase);

        // Fetch necessary dropdown data
        $cases = $this->criminalCaseRepository->pluck();
        $islands = $this->islandRepository->pluck();
        $offencesByCategory = $this->offenceCategoryRepository->groupOffencesByCategory();
        
        // Render the accused creation view with pre-selected case
        return view('oag.accused.create', [
            'cases' => $cases,
            'selected_case_id' => $id,
            'case' => $criminalCase,
            // Accused already added, so "add another" shows progress.
            'existingAccused' => $criminalCase->accused()->orderBy('id')->get(),
            'islands' => $islands,
            'offencesByCategory' => $offencesByCategory,
        ]);
    }
    
    /**
     * Store a newly created criminal case in storage.
     *
     * @param \App\Http\Requests\Oag\Crime\CriminalCaseStoreRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(\App\Http\Requests\Oag\Crime\CriminalCaseStoreRequest $request)
    {
        $data = $request->validated();

        $data['created_by'] = auth()->id(); // Set the current user as the creator
        $data['updated_by'] = null; // Initially set to null
    
        // Create the criminal case using the repository
        $criminalCase = $this->criminalCaseRepository->create($data);
    
        // Redirect to accused creation form with the newly created case ID
        return redirect()->route('crime.criminalCase.createAccused', $criminalCase->id)
            ->with('success', 'Case created successfully. Please add accused persons.');
    }
    
    /**
     * Display the specified criminal case.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function show($id)
    {
        $criminalCase = $this->criminalCaseRepository->getById($id);

        if (!$criminalCase) {
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'Criminal Case not found');
        }

        $this->assertCaseIsActionable($criminalCase);

        $criminalCase->load(['island', 'lawyer', 'allocatedBy', 'acceptedBy', 'accused.island', 'victims.island', 'offences.offenceCategory', 'createdBy', 'courtHearings']);

        // The same derived status/stage the case list and Crime Board show.
        $row = $this->criminalCaseRepository->getForDataTable((string) $criminalCase->case_file_number)->firstWhere('id', $criminalCase->id);
        $caseStatus = $row->case_status ?? ucfirst((string) $criminalCase->status);
        $stage = \App\Support\CrimeWorkflow::stageFor($caseStatus);

        $courtResults = \App\Support\CaseResult::history((int) $criminalCase->id);

        // A case is only ever closed via a review, so the closure reason (lack
        // of evidence, procedural error, etc.) lives on the review — surface it
        // so the Closed line can say why the file was closed.
        $closureReason = null;
        foreach ($this->caseReviewRepository->getReviewsByCaseId((int) $criminalCase->id) as $review) {
            if (in_array($review->evidence_status, ['insufficient_evidence', 'returned_to_police'], true)) {
                $closureReason = $review->reasonSummary() ?? $review->closure_reason_description;
            }
        }

        // Where the physical file is: a timeline derived from the workflow, plus
        // whether this viewer may confirm the paper folder reached the current step.
        $custody = \App\Support\CaseFileCustody::timeline($criminalCase);
        $canConfirmReceipt = auth()->user()->hasAnyRole(['user', 'dpp', 'ag', 'registrar', 'super_admin']);

        return view('oag.crime.show', compact('criminalCase', 'row', 'caseStatus', 'stage', 'courtResults', 'closureReason', 'custody', 'canConfirmReceipt'));
    }

    /**
     * Show the form for editing the specified criminal case.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function edit($id)
    {
        $criminalCase = $this->criminalCaseRepository->getById($id);
    
        if (!$criminalCase) {
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'Criminal Case not found');
        }

        abort_unless($criminalCase->canBeEditedBy(auth()->user()), 403, 'Only the Registrar (until a lawyer accepts the case) or the DPP can edit case details.');
        $this->assertCaseIsActionable($criminalCase);

        // Ensure correct date formatting
        $criminalCase->date_file_received = $this->formatDate($criminalCase->date_file_received);
        $criminalCase->date_of_incident = $this->formatDate($criminalCase->date_of_incident);
        $criminalCase->date_file_closed = $this->formatDate($criminalCase->date_file_closed);
    
        $islands = $this->islandRepository->pluck();
        $lawyers = $this->userRepository->pluck();
        $reasons = $this->reasonsForClosureRepository->pluck();
        $criminalCase->load(['accused', 'victims', 'lawyer', 'allocatedBy']);
    
        return view('oag.crime.edit')
            ->with('criminalCase', $criminalCase)
            ->with('islands', $islands)
            ->with('reasons', $reasons)
            ->with('lawyers', $lawyers);
    }
    
    /**
     * Format a date to Y-m-d or return null if invalid.
     *
     * @param mixed $date
     * @return string|null
     */
    private function formatDate($date)
    {
        // Check if date is a string and not null
        if ($date && is_string($date)) {
            try {
                // Create a DateTime object
                $dateTime = new \DateTime($date);
                return $dateTime->format('Y-m-d');
            } catch (\Exception $e) {
                // Handle the exception if the date is not valid
                return null;
            }
        }

        // Return null if date is not a valid string
        return null;
    }

    /**
     * Update the specified criminal case in storage.
     *
     * @param \App\Http\Requests\Oag\Crime\CriminalCaseUpdateRequest $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(\App\Http\Requests\Oag\Crime\CriminalCaseUpdateRequest $request, $id)
    {
        // Retrieve the criminal case
        $criminalCase = $this->criminalCaseRepository->getById($id);

        if (!$criminalCase) {
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'Criminal Case not found');
        }

        $data = $request->validated();

        $data['updated_by'] = auth()->id(); // Track who updated it
    
        // The lawyer can't be changed here: allocation and reallocation go
        // through allocateLawyer()/reallocateCase() (DPP or Case Allocator),
        // which also keep the reallocation history.
        unset($data['lawyer_id'], $data['status']);

        $before = $criminalCase->ageReferenceDate()->toDateString();
        // A corrected date cannot put someone's birth after the incident.
        $corrected = (clone $criminalCase)->fill(\Illuminate\Support\Arr::only($data, ['date_of_incident', 'date_file_received']));
        if ($corrected->ageReferenceDate()->toDateString() !== $before) {
            $bornAfter = array_filter($corrected->dateWarnings(), fn ($warning) => str_contains($warning, 'was born after'));
            if ($bornAfter) {
                throw \Illuminate\Validation\ValidationException::withMessages(['date_of_incident' => array_map(fn ($w) => "$w Check both dates.", array_values($bornAfter))]);
            }
        }
        $this->criminalCaseRepository->update($id, $data);

        // Ages are counted to the incident (or received) date; if that date
        // was corrected, recount everyone's age to the corrected date.
        $case = $criminalCase->fresh();
        if ($case->ageReferenceDate()->toDateString() !== $before) {
            foreach ($case->accused as $person) {
                if ($person->date_of_birth) {
                    $person->update(['age' => (string) $case->ageAtCase($person->date_of_birth)]);
                }
            }
            foreach ($case->victims as $person) {
                if ($person->date_of_birth) {
                    $age = $case->ageAtCase($person->date_of_birth);
                    $person->update(['age' => (string) $age, 'age_group' => match (true) {
                        $age < 13 => 'Under 13', $age < 15 => 'Under 15', $age < 18 => 'Under 18', default => 'Above 18',
                    }]);
                }
            }
        }

        return redirect()->route('crime.criminalCase.show', $id)
            ->with('success', 'Case details updated.');
    }
    


    /**
     * Remove the specified criminal case from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        $criminalCase = $this->criminalCaseRepository->getById($id);

        if (!$criminalCase) {
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'Criminal Case not found');
        }

        abort_unless(\App\Models\OAG\Crime\CriminalCase::canBeDeletedBy(auth()->user()), 403, 'Only the HOD can delete a case.');
        $this->assertCaseIsActionable($criminalCase);

        $deleted = $this->criminalCaseRepository->deleteById($id);

        if (!$deleted) {
            return redirect()->route('crime.criminalCase.index')
                ->with('error', 'Criminal Case not found or failed to delete');
        }

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'Case deleted successfully.');
    }

    /**
 * Show the form for creating a new victim for a specific case.
 *
 * @param int $id
 * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
 */
public function createVictim($id)
{
    // Attempt to find the criminal case
    $criminalCase = $this->criminalCaseRepository->getById($id);
    
    // If case not found, redirect with an error
    if (!$criminalCase) {
        return redirect()->route('crime.criminalCase.index')
            ->with('error', 'Criminal Case not found');
    }
    
    // Call the victim controller's createForCase method
    return app(VictimController::class)->createForCase($id);
}
/**
 * Show the form for creating a new incident for a specific case.
 *
 * @param int $id
 * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
 */
public function createIncident($id)
{
    // Attempt to find the criminal case
    $criminalCase = $this->criminalCaseRepository->getById($id);
    
    // If case not found, redirect with an error
    if (!$criminalCase) {
        return redirect()->route('crime.criminalCase.index')
            ->with('error', 'Criminal Case not found');
    }
    
    // Call the incident controller's createForCase method
    return app(IncidentController::class)->createForCase($id);
}

/**
 * Show form for creating an appeal case
 * 
 * @return \Illuminate\View\View
 */
/**
 * Show form for creating an appeal case
 *
 * @param int|null $id The ID of the original case (optional)
 * @return \Illuminate\View\View
 */

/**
 * Store a newly created appeal case
 * 
 * @param Request $request
 * @return \Illuminate\Http\RedirectResponse
 */


public function accept(\App\Http\Requests\Oag\Crime\CriminalCaseAcceptRequest $request, $id)
{
    $case = $this->criminalCaseRepository->getById($id);
    $user = auth()->user();

    $case->status = 'accepted';
    $case->rejection_reason = null;
    $case->accepted_at = now();
    $case->accepted_by = $user->id;
    $case->save();

    return back()->with('success', 'Case accepted successfully.');
}

public function showReallocationForm($id)
{
    abort_unless(auth()->user()->can('Reallocate:Case'), 403);
    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    abort_unless($case->canChangeLawyer(), 403, \App\Models\OAG\Crime\CriminalCase::CANNOT_CHANGE_LAWYER);
    // A lawyer who rejected the case may be given it again.
    $lawyers = \App\Models\User::role('user')->whereNull('blocked_at')->when($case->status !== 'rejected', fn ($q) => $q->where('id', '!=', $case->lawyer_id))
        ->orderBy('name')->pluck('name', 'id');
    return view('oag.crime.reallocate', compact('case', 'lawyers'));
}




public function reallocateCase(\App\Http\Requests\Oag\Crime\CriminalCaseReallocateRequest $request, $caseId)
{
    Log::info("Reallocation request received", ['case_id' => $caseId, 'request' => $request->all()]);

    $user = Auth::user();
    Log::info("Authenticated user", ['user_id' => $user->id, 'roles' => $user->getRoleNames()]);

    try {
        DB::transaction(function () use ($request, $caseId, $user) {

            $case = $this->criminalCaseRepository->getById($caseId);
            abort_if(!$case, 404);
            Log::info("Criminal case fetched", ['lawyer_id' => $case->lawyer_id]);

            // Create a new reallocation record
            $reallocation = CaseReallocation::create([
                'case_id' => $case->id,
                'from_lawyer_id' => $case->lawyer_id,
                'to_lawyer_id' => $request->to_lawyer_id,
                'reallocation_reason' => $request->reallocation_reason,
                'reallocation_date' => $request->reallocation_date,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            Log::info("Case reallocation created", ['reallocation_id' => $reallocation->id]);

            // Update the lawyer in the criminal case itself
           // Update the lawyer in the criminal case itself and change status
            $case->update([
                'lawyer_id' => $request->to_lawyer_id,
                'updated_by' => $user->id,
                'status' => 'reallocated',
            ]);


            Log::info("Case lawyer updated", ['new_lawyer_id' => $request->to_lawyer_id]);
        });

        return redirect()->route('crime.criminalCase.show', $caseId)
            ->with('success', 'Lawyer changed. ' . \App\Models\User::find($request->to_lawyer_id)->name . ' must now accept the case.');

    } catch (\Exception $e) {
        Log::error("Error during case reallocation", ['error' => $e->getMessage()]);
        return redirect()->back()->with('error', 'Reallocation failed. Please try again.');
    }
}

public function showReviewedCases($id)
{
    $this->assertCanViewRelatedRecords();

    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $this->assertCaseIsActionable($case);

    $caseReviews = $this->caseReviewRepository->getReviewsByCaseId($id);

    // dd($caseReviews);

    return view('oag.crime.case_reviews.reviewed', compact('caseReviews'));
}

public function showCourtCases($id)
{
    $this->assertCanViewRelatedRecords();

    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $this->assertCaseIsActionable($case);

    $courtCases = $this->courtCaseRepository->getCourtCasesByCaseId($id);

    // dd($courtCases);

    return view('oag.crime.case_reviews.courtcase', compact('courtCases'));
}

public function showAppealCases($id)
{
    $this->assertCanViewRelatedRecords();

    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $this->assertCaseIsActionable($case);

    $appealDetails = $this->appealDetailRepository->getAppealDetailsByCaseId($id);

    // dd($appealDetails);

    return view('oag.crime.appeal_details.appeal', compact('appealDetails'));
}


public function showcourtofappealcase($id)
{
    $this->assertCanViewRelatedRecords();

    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $this->assertCaseIsActionable($case);

    $appealDetails = $this->courtOfAppealRepository->getCourtOfAppealByCaseId($id);

    // dd($appealDetails);

    return view('oag.crime.court_of_appeals.appeal', compact('appealDetails'));
}

/**
 * Unified tabbed view of all four related-record types for a case
 * (Reviewed Cases, Court Cases, Appeal Cases, Court of Appeal Cases),
 * replacing the old dropdown of separate pages with one page.
 *
 * @param int $id Criminal case ID
 * @return \Illuminate\View\View
 */
public function showRelatedRecords($id)
{
    $this->assertCanViewRelatedRecords();

    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $this->assertCaseIsActionable($case);

    $caseReviews = $this->caseReviewRepository->getReviewsByCaseId($id);
    $courtCases = $this->courtCaseRepository->getCourtCasesByCaseId($id);
    $appealDetails = $this->appealDetailRepository->getAppealDetailsByCaseId($id);
    $courtOfAppeals = $this->courtOfAppealRepository->getCourtOfAppealByCaseId($id);
    // Each round of the brief/charge going to the DPP and AG (procedure 5-10).
    $submissions = \App\Models\OAG\Crime\AgReview::where('case_id', $id)
        ->with(['submittedBy', 'signedBy'])
        ->withCount('documents')
        ->orderByDesc('id')
        ->get();
    $case->loadMissing(['lawyer', 'island', 'accused']);

    return view('oag.crime.related_records.index', compact(
        'case',
        'submissions',
        'caseReviews',
        'courtCases',
        'appealDetails',
        'courtOfAppeals'
    ));
}

/**
 * Consolidated chronological timeline for a case: registration through
 * case review, court case, appeal, and court of appeal, all merged into
 * one ordered list instead of separate tabs.
 *
 * @param int $id Criminal case ID
 * @return \Illuminate\View\View
 */
public function showCaseTimeline($id)
{
    $this->assertCanViewRelatedRecords();

    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $this->assertCaseIsActionable($case);

    $case->load(['lawyer', 'island', 'accused.island', 'victims.island', 'offences', 'incidents.island', 'acceptedBy', 'rejectedBy', 'allocatedBy']);

    // Case progression order, used as a tiebreaker below: several of these
    // dates (e.g. charge_file_dated, appeal_filing_date) are DATE-only columns
    // that carry an implicit midnight time, while others (review_date) carry
    // a real time-of-day. Sorting purely by timestamp can then put a same-day
    // review after a same-day court filing purely because 00:00:00 < 22:09:00,
    // even though a review must always precede the filing it led to. The rank
    // below breaks ties by where the stage actually sits in the case's
    // lifecycle instead of by incidental time-of-day.
    $stageRank = [
        'Case Registered' => 1,
        'Case Allocated' => 2,
        'Case Accepted' => 3,
        'Case Rejected' => 3,
        'Review Started' => 4,
        'Case Reviewed' => 4,
        'Closed — Insufficient Evidence' => 4,
        'Submitted to DPP' => 5,
        'Returned by DPP' => 5,
        'DPP forwarded to AG' => 5,
        'Submitted to AG' => 5,
        'AG Approved' => 6,
        'Returned by AG' => 6,
        'Returned for Revision' => 6,
        'Returned to Police' => 7,
        'Back from Police' => 7,
        'Dispatched' => 7,
        'Court Case Filed' => 8,
        'New Trial Ordered' => 8,
        'Court Case Judgment' => 9,
        'Judgment Copies Recorded' => 9,
        'Appeal Lodged by Accused' => 10,
        'Appeal Allocated' => 10,
        'Appeal Filed' => 10,
        'Court of Appeal Filed' => 11,
        'Court of Appeal Judgment' => 12,
        'Signed Copy Received' => 8,
        'Court Notice Received' => 8,
        'Appeal Advised by AG' => 10,
        'OAG Appeal Outcome' => 10,
        'Case Closed' => 13,
    ];

    // Dates people type are Tarawa dates; moments the system stamps are stored
    // in UTC, so bring those to Tarawa before comparing or showing them.
    $stamped = fn ($moment) => $moment ? \Carbon\Carbon::parse($moment)->timezone('Pacific/Tarawa') : null;

    // A file that came back from the Police starts a new cycle of review and
    // approval, so its later steps belong after the whole earlier cycle.
    $policeReturns = \App\Models\OAG\Crime\PoliceReturn::where('case_id', $id)->orderBy('id')->get();
    $cameBack = $policeReturns->whereNotNull('received_back_at');

    // So does a new trial ordered on appeal: the earlier trial comes first.
    $trials = \App\Models\OAG\Crime\CourtCase::where('case_id', $id)->orderBy('id')->get()
        ->map(fn ($t) => ['id' => $t->id, 'order' => \App\Support\NewTrial::orderedBy($t)])->filter(fn ($t) => $t['order'])->values();
    $roundOf = fn ($record) => $cameBack->count()
        + ($record->retrial_id ? (int) $trials->search(fn ($t) => (int) $t['id'] === (int) $record->retrial_id) : $trials->count());
    $roundOn = fn ($date) => $cameBack->count()
        + $trials->filter(fn ($t) => \Carbon\Carbon::parse($t['order']->judgment_delivered_date)->toDateString() <= \Carbon\Carbon::parse($date)->toDateString())->count();

    $events = [];

    $events[] = [
        'date' => $case->date_file_received,
        'stage' => 'Case Registered',
        'icon' => 'fa-folder-open',
        'color' => 'primary',
        'summary' => "Case file {$case->case_file_number} received.",
    ];

    if ($case->date_of_allocation) {
        $events[] = [
            'date' => $case->date_of_allocation,
            'stage' => 'Case Allocated',
            'icon' => 'fa-user-check',
            'color' => 'primary',
            'summary' => trim(($case->lawyer ? 'Allocated to ' . $case->lawyer->name . '. ' : '')
                . ($case->allocatedBy ? 'Allocated by ' . $case->allocatedBy->name : '')),
        ];
    }

    if ($case->status === 'accepted' || $case->status === 'rejected') {
        // Prefer the precise accepted_at/rejected_at stamp; fall back to
        // updated_at only for cases accepted/rejected before those columns
        // existed, since that's the closest approximation available for them.
        $events[] = [
            'date' => $stamped($case->status === 'accepted'
                ? ($case->accepted_at ?? $case->updated_at)
                : ($case->rejected_at ?? $case->updated_at)),
            'stage' => $case->status === 'accepted' ? 'Case Accepted' : 'Case Rejected',
            'icon' => $case->status === 'accepted' ? 'fa-check-circle' : 'fa-times-circle',
            'color' => $case->status === 'accepted' ? 'success' : 'danger',
            'summary' => $case->status === 'accepted'
                ? ($case->acceptedBy ? 'Accepted by ' . $case->acceptedBy->name : null)
                : trim(($case->rejection_reason ?? '')
                    . ($case->rejectedBy ? ' — rejected by ' . $case->rejectedBy->name : '')),
        ];
    }

    // A case is only ever closed via a review (insufficient evidence /
    // returned to police), so the closure reason lives on case_reviews, not
    // on cases itself — captured here for display in Particulars of the Case.
    $closureReasonDescription = null;
    $dateFileClosed = null;

    foreach ($this->caseReviewRepository->getReviewsByCaseId($id) as $review) {
        // A review is only a recommendation until the DPP and AG approve it.
        // Older reviews that did close the file carry date_file_closed.
        $reviewStage = match (true) {
            $review->evidence_status === 'pending_review' => 'Review Started',
            $review->evidence_status === 'insufficient_evidence' && $review->date_file_closed => 'Closed — Insufficient Evidence',
            default => 'Case Reviewed',
        };

        $events[] = [
            'date' => $review->review_date,
            'stage' => $reviewStage,
            'icon' => $reviewStage === 'Closed — Insufficient Evidence' ? 'fa-undo' : 'fa-clipboard-check',
            'color' => ['Review Started' => 'info', 'Case Reviewed' => 'success'][$reviewStage] ?? 'danger',
            'summary' => 'Finding: ' . \App\Models\OAG\Crime\CaseReview::findingLabel($review->evidence_status)
                . ($review->created_by_name ? ' — reviewed by ' . $review->created_by_name : ''),
        ];

        if (in_array($review->evidence_status, ['insufficient_evidence', 'returned_to_police'])) {
            $closureReasonDescription = $review->closure_reason_description;
            $dateFileClosed = $review->date_file_closed;
        }
    }

    // Step 9 (Submit to AG for Final Review) and its decision — a case can be
    // rejected, revised and resubmitted multiple times, so each round of the
    // loop is its own pair of events.
    foreach ($this->agReviewRepository->getSubmissionsForCase($id) as $agReview) {
        $cycle = $cameBack->where('ag_review_id', '<', $agReview->id)->count();
        $events[] = [
            'cycle' => $cycle,
            'date' => $agReview->submitted_at,
            'stage' => $agReview->status ? 'Submitted to DPP' : 'Submitted to AG',
            'icon' => 'fa-paper-plane',
            'color' => 'info',
            'summary' => 'Submitted' . ($agReview->submittedBy ? ' by ' . $agReview->submittedBy->name : '')
                . ' recommending: ' . $agReview->recommendationLabel() . '.',
        ];

        if ($agReview->dpp_decided_at) {
            $forwarded = $agReview->forwarded_to_ag_at !== null;
            $events[] = [
                'cycle' => $cycle,
                'date' => $agReview->forwarded_to_ag_at ?? $stamped($agReview->dpp_decided_at),
                'stage' => $forwarded ? 'DPP forwarded to AG' : 'Returned by DPP',
                'icon' => $forwarded ? 'fa-share' : 'fa-undo',
                'color' => $forwarded ? 'info' : 'warning',
                'summary' => trim(($forwarded ? 'The DPP forwarded the file to the Attorney General.' : 'The DPP returned the file to the lawyer.')
                    . ($agReview->dpp_comments ? ' ' . $agReview->dpp_comments : '')),
            ];
        }

        if ($agReview->ag_decision === 'approved') {
            $events[] = [
                'cycle' => $cycle,
                'date' => $agReview->decision_date,
                'stage' => 'AG Approved',
                'icon' => 'fa-stamp',
                'color' => 'success',
                'summary' => $agReview->isProsecution()
                    ? 'Approved by the Attorney General' . ($agReview->isSigned()
                        ? ', who signed the charge electronically.'
                        : ($agReview->charge_signed_at ? ', who signed the charge.' : '.'))
                    : 'The Attorney General approved: ' . $agReview->recommendationLabel() . '.',
            ];
        } elseif ($agReview->ag_decision === 'rejected') {
            $events[] = [
                'cycle' => $cycle,
                'date' => $agReview->decision_date,
                'stage' => 'Returned by AG',
                'icon' => 'fa-undo',
                'color' => 'danger',
                'summary' => trim('Returned by the Attorney General to the DPP with comments.'
                    . ($agReview->ag_comments ? ' ' . $agReview->ag_comments : '')),
            ];
        }
    }

    // Step 10 (Registry Dispatch to High Court).
    foreach ($this->registryDispatchRepository->getByCaseId($id) as $dispatch) {
        $events[] = [
            'date' => $dispatch->date_dispatched,
            'stage' => 'Dispatched',
            'icon' => 'fa-truck',
            'color' => 'primary',
            'summary' => trim('Dispatched to ' . $dispatch->dispatched_to . '.'
                . ($dispatch->dispatchedBy ? ' Dispatched by ' . $dispatch->dispatchedBy->name . '.' : '')),
        ];
    }

    // The court's signed copy of the charge back at the Registry, and the
    // notices collected from the court's pigeon hole (PTC, hearings).
    foreach ($this->registryDispatchRepository->getByCaseId($id) as $dispatch) {
        if ($dispatch->copy_returned_at) {
            $events[] = [
                'date' => $stamped($dispatch->copy_returned_at),
                'stage' => 'Signed Copy Received',
                'icon' => 'fa-reply',
                'color' => 'primary',
                'summary' => 'Signed copy of the charge received from the court'
                    . ($dispatch->given_to_lawyer_at && $case->lawyer ? ' and given to ' . $case->lawyer->name : '') . '.',
            ];
        }
    }
    foreach (\App\Models\OAG\Crime\CourtNotice::where('case_id', $id)->orderBy('received_at')->get() as $notice) {
        $events[] = [
            'cycle' => $roundOn($notice->received_at),
            'date' => $notice->received_at,
            'stage' => 'Court Notice Received',
            'icon' => 'fa-envelope-open-text',
            'color' => 'secondary',
            'summary' => trim($notice->notice_type . ($notice->notice_details ? ': ' . \Illuminate\Support\Str::limit($notice->notice_details, 160) : '') . '.'
                . ($notice->given_to_lawyer_at ? ' Given to the lawyer.' : '')),
        ];
    }

    // Procedure 16: the AG advises an OAG appeal on a lost case, and its outcome.
    foreach (\App\Models\OAG\Crime\AppealAssessment::where('case_id', $id)->whereNotNull('ag_decided_at')->orderBy('ag_decided_at')->get() as $assessment) {
        $events[] = [
            'cycle' => $roundOf($assessment),
            'date' => $stamped($assessment->ag_decided_at),
            'stage' => $assessment->isNoAppeal() ? 'AG Decided Not to Appeal' : 'Appeal Advised by AG',
            'icon' => 'fa-balance-scale',
            'color' => 'warning',
            'summary' => trim(($assessment->isNoAppeal() ? 'The Attorney General decided not to appeal.' : 'The Attorney General advised an appeal.') . ($assessment->ag_comments ? ' ' . $assessment->ag_comments : '')),
        ];
        if ($assessment->appeal_outcome) {
            $events[] = [
                'cycle' => $roundOf($assessment),
                'date' => $assessment->appeal_outcome_date,
                'stage' => 'OAG Appeal Outcome',
                'icon' => 'fa-gavel',
                'color' => $assessment->appeal_outcome === 'dismissed' ? 'danger' : 'success',
                'summary' => (\App\Models\OAG\Crime\AppealAssessment::OUTCOMES[$assessment->appeal_outcome] ?? ucfirst($assessment->appeal_outcome)) . '.'
                    . ($assessment->appeal_outcome_notes ? ' ' . $assessment->appeal_outcome_notes : ''),
            ];
        }
    }

    if ($case->status === 'closed' && $case->closed_at) {
        $closedBy = $case->closed_by ? \App\Models\User::find($case->closed_by) : null;
        $events[] = [
            'cycle' => $cameBack->count() + $trials->count(),
            'date' => $case->closed_at,
            'stage' => 'Case Closed',
            'icon' => 'fa-lock',
            'color' => 'success',
            'summary' => trim('Case closed' . ($closedBy ? ' by ' . $closedBy->name : '') . '.' . ($case->closure_notes ? ' ' . $case->closure_notes : '')),
        ];
    }

    // Procedure 15(2)-(3): judgment copies recorded; appeal by the accused.
    foreach (\App\Models\OAG\Crime\CourtCase::where('case_id', $id)->whereNotNull('judgment_copies_distributed_at')->get() as $judged) {
        $events[] = [
            'cycle' => $roundOf($judged),
            'date' => $judged->judgment_copies_distributed_at,
            'stage' => 'Judgment Copies Recorded',
            'icon' => 'fa-copy',
            'color' => 'secondary',
            'summary' => 'Judgment recorded by the law clerk; copies given to the AG and the law librarian.',
        ];
    }
    foreach (\App\Models\OAG\Crime\AppealNotice::with('allocatedLawyer')->where('case_id', $id)->orderBy('id')->get() as $notice) {
        $events[] = [
            'cycle' => $roundOf($notice),
            'date' => $notice->received_date,
            'stage' => 'Appeal Lodged by Accused',
            'icon' => 'fa-file-import',
            'color' => 'danger',
            'summary' => 'Appeal by the accused recorded by the Registry and brought to the AG.',
        ];
        if ($notice->allocated_at) {
            $events[] = [
                'cycle' => $roundOf($notice),
                'date' => $stamped($notice->allocated_at),
                'stage' => 'Appeal Allocated',
                'icon' => 'fa-user-check',
                'color' => 'warning',
                'summary' => 'Appeal allocated to ' . ($notice->allocatedLawyer->name ?? 'a lawyer') . '.',
            ];
        }
    }

    // Procedure 11-12: the Registry returns the file to the Police.
    foreach ($policeReturns as $return) {
        $cycle = $cameBack->where('id', '<', $return->id)->count() + ($return->reason === 'judgment_won' ? $trials->count() : 0);
        $events[] = [
            'cycle' => $cycle,
            'date' => $return->date_returned,
            'stage' => 'Returned to Police',
            'icon' => 'fa-undo-alt',
            'color' => 'secondary',
            'summary' => 'File returned to the Police by the Registry (' . $return->reasonLabel() . ')'
                . ($return->received_by ? ', received by ' . $return->received_by : '') . '.',
        ];
        if ($return->received_back_at) {
            $events[] = [
                'cycle' => $cycle,
                'date' => $return->received_back_at,
                'stage' => 'Back from Police',
                'icon' => 'fa-inbox',
                'color' => 'success',
                'summary' => trim('The Police sent the file back after further investigation. ' . $return->received_back_notes),
            ];
        }
    }

    foreach ($this->courtCaseRepository->getCourtCasesByCaseId($id) as $courtCase) {
        $order = $trials->first(fn ($t) => (int) $t['id'] === (int) $courtCase->id)['order'] ?? null;
        $events[] = [
            'cycle' => $roundOf($courtCase),
            'date' => $order->judgment_delivered_date ?? $courtCase->charge_file_dated,
            'stage' => $order ? 'New Trial Ordered' : 'Court Case Filed',
            'icon' => 'fa-gavel',
            'color' => 'warning',
            'summary' => $courtCase->high_court_case_number
                ? 'High Court Case ' . $courtCase->high_court_case_number . '.'
                : null,
        ];

        if ($courtCase->judgment_delivered_date) {
            $events[] = [
                'cycle' => $roundOf($courtCase),
                'date' => $courtCase->judgment_delivered_date,
                'stage' => 'Court Case Judgment',
                'icon' => 'fa-gavel',
                'color' => 'warning',
                'summary' => trim(($courtCase->verdict ? 'Verdict: ' . (\App\Models\OAG\Crime\CourtCase::VERDICTS[$courtCase->verdict] ?? ucfirst(str_replace('_', ' ', $courtCase->verdict))) . '. ' : '')
                    . ($courtCase->court_outcome ? 'Outcome: ' . (\App\Models\OAG\Crime\CourtCase::OUTCOMES[$courtCase->court_outcome] ?? ucfirst($courtCase->court_outcome)) . '.' : '')) ?: null,
            ];
        }
    }

    $appealDetails = $this->appealDetailRepository->getAppealDetailsByCaseId($id);

    foreach ($appealDetails as $appeal) {
        $events[] = [
            'cycle' => $roundOf($appeal),
            'date' => $appeal->appeal_filing_date,
            'stage' => 'Appeal Filed',
            'icon' => 'fa-balance-scale',
            'color' => 'danger',
            'summary' => trim(($appeal->appeal_case_number ? 'Appeal Case ' . $appeal->appeal_case_number . '. ' : '')
                . ($appeal->verdict ? 'Verdict: ' . ucfirst(str_replace('_', ' ', $appeal->verdict)) . '. ' : '')
                . ($appeal->court_outcome ? 'Outcome: ' . ucfirst($appeal->court_outcome) . '.' : '')),
        ];
    }

    foreach ($this->courtOfAppealRepository->getCourtOfAppealByCaseId($id) as $coa) {
        $events[] = [
            'cycle' => $roundOf($coa),
            'date' => $coa->appeal_filing_date,
            'stage' => 'Court of Appeal Filed',
            'icon' => 'fa-gavel',
            'color' => 'success',
            'summary' => trim(($coa->appeal_case_number ? 'Appeal Case ' . $coa->appeal_case_number . '. ' : '')
                . ($coa->court_outcome ? 'Outcome: ' . ($coa->court_outcome === \App\Support\NewTrial::OUTCOME ? 'New trial ordered' : ucfirst($coa->court_outcome)) . '.' : '')),
        ];

        if ($coa->judgment_delivered_date) {
            $events[] = [
                'cycle' => $roundOf($coa),
                'date' => $coa->judgment_delivered_date,
                'stage' => 'Court of Appeal Judgment',
                'icon' => 'fa-gavel',
                'color' => 'success',
                'summary' => $coa->court_outcome ? 'Outcome: ' . ($coa->court_outcome === \App\Support\NewTrial::OUTCOME ? 'New trial ordered' : ucfirst($coa->court_outcome)) : null,
            ];
        }
    }

    // The Register of Proceedings represents a fixed legal-process pipeline
    // (registered -> allocated -> accepted/rejected -> reviewed -> court case
    // -> appeal -> court of appeal), so stage order is the primary sort key.
    // Recorded dates are not reliable as the primary key: they're entered
    // independently per module and can be out of real-world sequence (e.g. a
    // court case's charge_file_dated entered earlier than the case's own
    // date_file_received). Date is only used to order events that share the
    // same stage (e.g. two appeals).
    $cycleOf = fn ($event, $rank) => $event['cycle'] ?? ($rank <= 3 ? 0 : $cameBack->count());
    usort($events, function ($a, $b) use ($stageRank, $cycleOf) {
        $rankA = $stageRank[$a['stage']] ?? 99;
        $rankB = $stageRank[$b['stage']] ?? 99;

        if ($cycleOf($a, $rankA) !== $cycleOf($b, $rankB)) {
            return $cycleOf($a, $rankA) <=> $cycleOf($b, $rankB);
        }

        if ($rankA !== $rankB) {
            return $rankA <=> $rankB;
        }

        return strtotime($a['date'] ?? 'now') <=> strtotime($b['date'] ?? 'now');
    });

    // Group the register into the procedure's phases for the on-screen timeline.
    $phaseByRank = [
        1 => 'Registration', 2 => 'Registration', 3 => 'Registration',
        4 => 'Case review',
        5 => 'DPP and AG', 6 => 'DPP and AG',
        7 => 'Registry',
        8 => 'Court', 9 => 'Court',
        10 => 'Appeal',
        11 => 'Court of Appeal', 12 => 'Court of Appeal',
        13 => 'Closed',
    ];
    // A date earlier than an earlier step's is almost always a typing error
    // (e.g. a judgment dated years before the charge was filed): flag it.
    $latestSoFar = null;
    foreach ($events as &$event) {
        // Compare calendar dates only, whatever time zone each one carries.
        $d = $event['date'] ? \Carbon\Carbon::parse(\Carbon\Carbon::parse($event['date'])->toDateString()) : null;
        $event['date_out_of_order'] = $d && $latestSoFar && $d->lt($latestSoFar);
        if ($d && (!$latestSoFar || $d->gt($latestSoFar))) {
            $latestSoFar = $d;
        }
    }
    unset($event);
    foreach ($events as &$event) {
        $event['phase'] = $phaseByRank[$stageRank[$event['stage']] ?? 99] ?? 'Other';
    }
    unset($event);

    return view('oag.crime.related_records.timeline', compact('case', 'events', 'closureReasonDescription', 'dateFileClosed', 'appealDetails'));
}

/**
 * Show the lawyer allocation form for a specific case.
 *
 * @param int $id Criminal case ID
 * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
 */
public function showAllocationForm($id)
{
    abort_unless(auth()->user()->can('Allocate:Case'), 403);
    // Attempt to find the criminal case
    $criminalCase = $this->criminalCaseRepository->getById($id);
    
    // If case not found, redirect with an error
    if (!$criminalCase) {
        return redirect()->route('crime.criminalCase.index')
            ->with('error', 'Criminal Case not found');
    }
    
    $criminalCase->loadMissing(['accused', 'victims', 'offences', 'island']);

    // Only lawyers can be allocated (CriminalCaseAllocateRequest), shown
    // with how many cases each already holds, lightest load first.
    $active = \App\Models\OAG\Crime\CriminalCase::whereIn('status', ['allocated', 'reallocated', 'accepted'])
        ->whereNotNull('lawyer_id')
        ->selectRaw('lawyer_id, status, COUNT(*) as n')
        ->groupBy('lawyer_id', 'status')
        ->get()
        ->groupBy('lawyer_id');
    $lawyers = \App\Models\User::role('user')->whereNull('blocked_at')->orderBy('name')->get()->map(function ($lawyer) use ($active) {
        $rows = $active->get($lawyer->id, collect());
        $lawyer->awaiting_acceptance = (int) $rows->whereIn('status', ['allocated', 'reallocated'])->sum('n');
        $lawyer->in_hand = (int) $rows->where('status', 'accepted')->sum('n');
        $lawyer->load_total = $lawyer->awaiting_acceptance + $lawyer->in_hand;
        return $lawyer;
    })->sortBy([['load_total', 'asc'], ['name', 'asc']])->values();

    return view('oag.crime.allocate_lawyer', compact('criminalCase', 'lawyers'));
}

/**
 * Process lawyer allocation to a specific case.
 *
 * @param \App\Http\Requests\Oag\Crime\CriminalCaseAllocateRequest $request
 * @param int $id Criminal case ID
 * @return \Illuminate\Http\RedirectResponse
 */
public function allocateLawyer(\App\Http\Requests\Oag\Crime\CriminalCaseAllocateRequest $request, $id)
{
    $case = $this->criminalCaseRepository->getById($id);
    abort_if(!$case, 404);
    $user = auth()->user();

    Log::info('Reallocation request received', [
        'case_id' => $id,
        'request' => $request->all()
    ]);
    Log::info('Authenticated user', [
        'user_id' => $user->id,
        'roles' => $user->roles->pluck('name')
    ]);
    Log::info('Criminal case fetched', [
        'lawyer_id' => $case->lawyer_id
    ]);

    $validated = $request->validated();

    DB::beginTransaction();

    try {
        $isReallocation = !is_null($case->lawyer_id);

        if ($isReallocation) {
            // Reallocation case — record it
            $this->caseReallocationRepository->create([
                'case_id' => $case->id,
                'from_lawyer_id' => $case->lawyer_id,
                'to_lawyer_id' => $validated['to_lawyer_id'],
                'reallocation_reason' => $validated['reallocation_reason'] ?? null,
                'reallocation_date' => $validated['reallocation_date'],
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);
        }

        // Update the case regardless
        $updateData = [
            'reallocation_reason' => $validated['reallocation_reason'] ?? null,
            'reallocation_date' => $validated['reallocation_date'],
            'lawyer_id' => $request->to_lawyer_id,
            'status' => $isReallocation ? 'reallocated' : 'allocated',
            'updated_by' => $user->id,
        ];

        // Only stamp the original allocation event once — a reallocation
        // changes the assigned lawyer but is not a new "Case Allocated" event.
        if (!$isReallocation) {
            $updateData['date_of_allocation'] = $validated['reallocation_date'];
            $updateData['allocated_by'] = $user->id;
        }

        $this->criminalCaseRepository->update($case->id, $updateData);
        Log::info('Updating lawyer_id', [
            'lawyer_id' => $validated['to_lawyer_id']
        ]);
        
        DB::commit();

        return redirect()
            ->route('crime.criminalCase.index')
            ->with('success', $isReallocation ? 'Lawyer reallocated successfully.' : 'Lawyer allocated successfully.');
    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('Error during case reallocation', [
            'error' => $e->getMessage()
        ]);
        return back()->withErrors('An error occurred while allocating the lawyer.');
    }
}


}
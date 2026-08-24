<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Repositories\Oag\Crime\IncidentRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\IslandRepository;
use App\Repositories\Oag\Crime\UserRepository;
use Illuminate\Http\Request;

class IncidentController extends Controller
{
    protected $incidentRepository;
    protected $criminalCaseRepository;
    protected $islandRepository;
    protected $userRepository;

    /**
     * IncidentController constructor.
     *
     * @param IncidentRepository $incidentRepository
     * @param CriminalCaseRepository $criminalCaseRepository
     * @param IslandRepository $islandRepository
     * @param UserRepository $userRepository
     */
    public function __construct(
        IncidentRepository $incidentRepository, 
        CriminalCaseRepository $criminalCaseRepository,
        IslandRepository $islandRepository,
        UserRepository $userRepository
    ) {
        $this->incidentRepository = $incidentRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->islandRepository = $islandRepository;
        $this->userRepository = $userRepository;
    }

    /**
 * Show form for creating an incident for a specific case.
 * 
 * @param int $id Criminal case ID
 * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
 */
public function createForCase($id)
{
    // Verify case exists
    $criminalCase = $this->criminalCaseRepository->getById($id);
    
    if (!$criminalCase) {
        return redirect()->route('crime.criminalCase.index')
            ->with('error', 'Criminal Case not found');
    }
    
    // Get necessary data for dropdowns
    $cases = $this->criminalCaseRepository->pluck();
    $islands = $this->islandRepository->pluck();
    $lawyers = $this->userRepository->pluck();
    
    // If lawyer is assigned to case, pre-select them
    $preSelectedLawyer = $criminalCase->lawyer_id ?? null;
    
    return view('oag.incident.create', [
        'cases' => $cases,
        'islands' => $islands,
        'lawyers' => $lawyers,
        'selected_case_id' => $id,
        'selected_lawyer_id' => $preSelectedLawyer
    ]);
}

   /**
 * Store a newly created incident in storage.
 *
 * @param Request $request
 * @return Response
 */
public function store(Request $request)
{
    // Part of the case-registration intake wizard — Registrar-only, same
    // gate as creating the case itself.
    abort_unless(auth()->user()->can('Create:Case'), 403);

    // Validate request data
    $data = $request->validate([
        'case_id' => 'required|exists:cases,id',
        'lawyer_id' => ['required', 'exists:users,id', new \App\Rules\UserHasRole('user')],
        'island_id' => 'required|exists:islands,id',
        'date_of_incident_start' => 'required|date',
        'date_of_incident_end' => 'nullable|date|after_or_equal:date_of_incident_start',
        'place_of_incident' => 'required|string|max:255',
    ]);
    
    // Add tracking fields
    $data['created_by'] = auth()->id();
    $data['updated_by'] = null;
    
    // Optional logging
    \Log::info('Creating incident with data:', $data);
    
    // Create the incident
    $incident = $this->incidentRepository->create($data);

    if ($incident) {
        // Check if we should add another incident
        if ($request->has('add_another_incident') && $request->input('add_another_incident') == 1) {
            return redirect()->route('crime.criminalCase.createIncident', ['id' => $data['case_id']])
                ->with('success', 'Incident added successfully. Add another incident.');
        }
        
        // Check if we should return to case
        if ($request->has('return_to_case') && $request->input('return_to_case') == 1) {
            return redirect()->route('crime.criminalCase.show', $data['case_id'])
                ->with('success', 'Incident added successfully.');
        }
        
        // Default (plain "Create Incident", neither add-another nor
        // return-to-case): incidents are always entered in the context of a
        // case, so land back on that case rather than a standalone list.
        return redirect()->route('crime.criminalCase.show', $data['case_id'])
            ->with('success', 'Incident created successfully.');
    } else {
        return redirect()->back()
            ->with('error', 'Failed to create incident.');
    }
}
}

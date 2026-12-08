<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Repositories\Oag\Crime\AccusedRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\IslandRepository;

use App\Repositories\Oag\Crime\OffenceRepository;
use App\Repositories\Oag\Crime\OffenceCategoryRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use DataTables;

class AccusedController extends Controller
{
    use \App\Http\Controllers\Concerns\AuthorizesCriminalCase;

    protected $accusedRepository;
    protected $criminalCaseRepository;
    protected $islandRepository;
    
    protected $offenceRepository;
    protected $offenceCategoryRepository;

    /**
     * AccusedController constructor.
     *
     * @param AccusedRepository $accusedRepository
     */
    public function __construct(
        AccusedRepository $accusedRepository, 
        CriminalCaseRepository $criminalCaseRepository,
        IslandRepository $islandRepository,
        OffenceRepository $offenceRepository, OffenceCategoryRepository $offenceCategoryRepository)
    {
        $this->accusedRepository = $accusedRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->islandRepository = $islandRepository;
       
        $this->offenceRepository = $offenceRepository;
        $this->offenceCategoryRepository = $offenceCategoryRepository;
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');

        $query = $this->accusedRepository->getForDataTable($search);

        // The list only offers Edit and Delete where they are allowed.
        $editable = $this->editablePeopleCaseIds();

        return DataTables::of($query)
            ->addColumn('can_edit', fn ($person) => isset($editable[$person->case_id]))
            ->make(true);
    }

    /**
     * Display a listing of the accused.
     *
     * @return Response
     */
    public function index()
    {
        return view('oag.accused.index');
    }

    /**
     * Show the form for creating a new accused.
     *
     * @return Response
     */
    public function create()
    {
        $this->assertMayAddPeople();

        $cases = $this->criminalCaseRepository->pluck();
        $islands = $this->islandRepository->pluck();
        
        $offencesByCategory = $this->offenceRepository->pluck(); // Ensure this contains data as expected
        $categories = $this->offenceCategoryRepository->pluck();
    
        return view('oag.accused.create')
            ->with('islands', $islands)
            ->with('cases', $cases)
            ->with('offencesByCategory', $offencesByCategory)
            ->with('selected_case_id', null);
    }
    

    /**
 * Store a newly created accused in storage.
 *
 * @param Request $request
 * @return \Illuminate\Http\RedirectResponse
 */
public function store(Request $request)
{
    $this->assertMayAddPeople();
    if ($chosenCase = \App\Models\OAG\Crime\CriminalCase::find((int) $request->input('case_id'))) {
        $this->assertCanEditPeopleOn($chosenCase);
    }

    $personRules = [
        'first_name'    => 'required|string|max:255',
        'last_name'     => 'required|string|max:255',
        'gender'        => 'required|in:Male,Female,Other',
        'date_of_birth' => array_filter(['bail', 'required', 'date', 'before_or_equal:' . now('Pacific/Tarawa')->toDateString(), $chosenCase?->dateOfBirthRule()]),
        'address'       => 'nullable|string',
        'contact'       => 'nullable|string|max:255',
        'phone'         => 'nullable|string|max:20',
        'island_id'     => 'required|exists:islands,id',
    ];

    // Several accused can be added at once (accused[0][first_name], ...);
    // a single person in flat fields is still accepted.
    if ($request->has('accused')) {
        $rules = ['case_id' => 'required|exists:cases,id', 'accused' => 'required|array|min:1|max:30'];
        foreach ($personRules as $field => $rule) {
            $rules["accused.*.$field"] = $rule;
        }
        $data = $request->validate($rules, [], $this->accusedAttributeNames($request));
        $people = array_values($data['accused']);
    } else {
        $data = $request->validate(['case_id' => 'required|exists:cases,id'] + $personRules);
        $people = [array_intersect_key($data, $personRules)];
    }

    $caseId = (int) $data['case_id'];
    $case = \App\Models\OAG\Crime\CriminalCase::findOrFail($caseId);
    \Illuminate\Support\Facades\DB::transaction(function () use ($people, $caseId, $case) {
        foreach ($people as $person) {
            // Age at the time of the incident (or when the file was
            // received), so it stays as recorded and does not count up.
            $this->accusedRepository->create($person + [
                'case_id' => $caseId,
                'age' => (string) $case->ageAtCase($person['date_of_birth']),
                'created_by' => auth()->id(),
                'updated_by' => null,
            ]);
        }
    });

    $names = collect($people)->map(fn ($p) => trim($p['first_name'] . ' ' . $p['last_name']))->implode(', ');
    $saved = count($people) === 1 ? "Accused $names added." : count($people) . " accused added: $names.";

    if ($request->input('continue_to_victim') == 1) {
        return redirect()->route('crime.criminalCase.createVictim', $caseId)
            ->with('success', "$saved Now add the victims.");
    }

    if ($request->input('add_another_accused') == 1) {
        return redirect()->route('crime.criminalCase.createAccused', $caseId)
            ->with('success', "$saved Add another accused.");
    }

    return redirect()->route('crime.criminalCase.show', $caseId)->with('success', $saved);
}

/** "Accused 2 — first name" instead of "accused.1.first_name" in messages. */
private function accusedAttributeNames(Request $request): array
{
    $names = [];
    foreach (array_keys((array) $request->input('accused', [])) as $n => $key) {
        foreach (['first_name' => 'first name', 'last_name' => 'last name', 'gender' => 'gender', 'date_of_birth' => 'date of birth',
                  'address' => 'address', 'contact' => 'contact', 'phone' => 'phone', 'island_id' => 'home island'] as $field => $label) {
            $names["accused.$key.$field"] = 'Accused ' . ($n + 1) . ' — ' . $label;
        }
    }
    return $names;
}





    /**
     * Display the specified accused.
     *
     * @param int $id
     * @return Response
     */
    public function show($id)
    {
        $accused = $this->accusedRepository->getById($id);
        $islands = $this->islandRepository->pluck();
       
        $cases = $this->criminalCaseRepository->pluck();

        if (!$accused) {
            return response()->json(['message' => 'Accused not found'], Response::HTTP_NOT_FOUND);
        }

        return view('oag.accused.show')
        ->with('cases', $cases)
        ->with('islands', $islands)
       
        ->with('accused', $accused);
    }

    /**
     * Show the form for editing the specified accused.
     *
     * @param int $id
     * @return Response
     */
    public function edit($id)
    {
        // Retrieve the specific accused record to edit
        $accused = $this->accusedRepository->getById($id);
    
        // Ensure the accused exists
        if (!$accused) {
            return redirect()->route('crime.accused.index')->with('error', 'Accused not found.');
        }
    
        $this->assertCanEditPeopleOn(\App\Models\OAG\Crime\CriminalCase::findOrFail($accused->case_id));

        // Retrieve necessary lists for the form
        $cases = $this->criminalCaseRepository->pluck();
        $islands = $this->islandRepository->pluck();
       
        $offencesByCategory = $this->offenceRepository->pluck();
        $categories = $this->offenceCategoryRepository->pluck();
    
        return view('oag.accused.edit')
            ->with('accused', $accused) // Pass the accused record
            ->with('accusedOffences', $accused->offences()->pluck('offences.id')->all())
            ->with('islands', $islands)
            
            ->with('cases', $cases)
            ->with('offencesByCategory', $offencesByCategory) // Correct variable name
            ->with('categories', $categories); // Include categories if necessary
    }
    

    /**
     * Update the specified accused in storage.
     *
     * @param Request $request
     * @param int $id
     * @return Response
     */
   /**
 * Update the specified accused in storage.
 *
 * @param Request $request
 * @param int $id
 * @return Response
 */
public function update(Request $request, $id)
{
    \Log::info('Update method called for accused ID: ' . $id);
    
    // Find the accused record first
    $accused = $this->accusedRepository->getById($id);
    
    if (!$accused) {
        \Log::error('Accused not found with ID: ' . $id);
        return redirect()->route('crime.accused.index')
            ->with('error', 'Accused not found');
    }
    
    $this->assertCanEditPeopleOn(\App\Models\OAG\Crime\CriminalCase::findOrFail($accused->case_id));

    // Validate request data
    $data = $request->validate([
        'case_id' => 'required|exists:cases,id',
        'first_name' => 'required|string|max:255',
        'last_name' => 'required|string|max:255',
        // Not asked for at registration, so it may be blank.
        'accused_particulars' => 'nullable|string',
        'gender' => 'required|in:Male,Female,Other',
        'date_of_birth' => array_filter(['bail', 'required', 'date', \App\Models\OAG\Crime\CriminalCase::find((int) $request->input('case_id'))?->dateOfBirthRule()]),
        'offences' => 'nullable|array',
        'offences.*' => 'exists:offences,id',
        'custom_offence' => 'nullable|string|max:255',
    ]);
    
    \Log::info('Validated update data:', $data);

    // Age at the case's incident date, recalculated only because the date
    // of birth may have been corrected - not counted to today.
    $case = \App\Models\OAG\Crime\CriminalCase::findOrFail($data['case_id']);
    // Moving the person to another case needs the right to edit that one too.
    $this->assertCanEditPeopleOn($case);
    $data['age'] = (string) $case->ageAtCase($data['date_of_birth']);

    // Set updated_by to current user
    $data['updated_by'] = auth()->id();
    
    // Update the accused record
    $updated = $this->accusedRepository->update($id, $data);
    
    if (!$updated) {
        \Log::error('Failed to update accused with ID: ' . $id);
        return redirect()->route('crime.accused.index')
            ->with('error', 'Failed to update accused');
    }
    
    // Handle offences relationship
    if (isset($data['offences'])) {
        try {
            // Use sync instead of attach for updates to prevent duplicates
            $accused->offences()->sync($data['offences']);
            
            // Log the synced offences for debugging
            $syncedOffences = $accused->offences()->select('offences.id as offence_id')->pluck('offence_id')->toArray();
            \Log::info('Synced offences for accused ID ' . $id . ':', $syncedOffences);
        } catch (\Exception $e) {
            \Log::error('Error syncing offences: ' . $e->getMessage());
            // Continue execution even if syncing fails
        }
    } else {
        // If no offences selected, detach all
        $accused->offences()->detach();
        \Log::info('All offences detached for accused ID: ' . $id);
    }
    
    // Handle custom offence if provided
    if (!empty($data['custom_offence'])) {
        try {
            // Save custom offence to the accused
            $accused->custom_offence = $data['custom_offence'];
            $accused->save();
            \Log::info('Custom offence saved for accused ID ' . $id . ': ' . $data['custom_offence']);
        } catch (\Exception $e) {
            \Log::error('Error saving custom offence: ' . $e->getMessage());
        }
    } else if (isset($data['custom_offence'])) {
        // Clear custom offence if empty string was submitted
        $accused->custom_offence = null;
        $accused->save();
        \Log::info('Custom offence cleared for accused ID: ' . $id);
    }
    
    \Log::info('Accused updated successfully. ID: ' . $id);
    
    return redirect()->route('crime.accused.index')
        ->with('success', 'Accused updated successfully.');
}
    


    
    /**
     * Remove the specified accused from storage.
     *
     * @param int $id
     * @return Response
     */
    public function destroy($id)
    {
        if ($person = $this->accusedRepository->getById($id)) {
            $this->assertCanEditPeopleOn(\App\Models\OAG\Crime\CriminalCase::findOrFail($person->case_id));
        }

        $deleted = $this->accusedRepository->deleteById($id);

        if (!$deleted) {
            return response()->json(['message' => 'Accused not found or failed to delete'], Response::HTTP_NOT_FOUND);
        }

        return response()->json(['message' => 'Accused deleted successfully']);
    }
}

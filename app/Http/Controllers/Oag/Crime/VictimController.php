<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Repositories\Oag\Crime\VictimRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\IslandRepository;
use App\Repositories\Oag\Crime\UserRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use DataTables;

class VictimController extends Controller
{
    use \App\Http\Controllers\Concerns\AuthorizesCriminalCase;

    protected $victimRepository;
    protected $criminalCaseRepository;
    protected $islandRepository;
    protected $userRepository;

    /**
     * VictimController constructor.
     *
     * @param VictimRepository $victimRepository
     * @param CriminalCaseRepository $criminalCaseRepository
     * @param IslandRepository $islandRepository
     * @param UserRepository $userRepository
     */
    public function __construct(
        VictimRepository $victimRepository,
        CriminalCaseRepository $criminalCaseRepository,
        IslandRepository $islandRepository,
        UserRepository $userRepository
    ) {
        $this->victimRepository = $victimRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->islandRepository = $islandRepository;
        $this->userRepository = $userRepository;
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
        $query = $this->victimRepository->getForDataTable($search);
        // The list only offers Edit and Delete where they are allowed.
        $editable = $this->editablePeopleCaseIds();

        return DataTables::of($query)
            ->addColumn('can_edit', fn ($person) => isset($editable[$person->case_id]))
            ->make(true);
    }

    /**
     * Display a listing of the victims.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        return view('oag.victim.index');
    }

    /**
     * Show the form for creating a new victim.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $this->assertMayAddPeople();

        $cases = $this->criminalCaseRepository->pluck();
        $islands = $this->islandRepository->pluck();
        $councils = $this->userRepository->pluck();
        
        return view('oag.victim.create', [
            'islands' => $islands,
            'councils' => $councils,
            'cases' => $cases,
            'selected_case_id' => null
        ]);
    }
    
    /**
     * Show form for creating a victim for a specific case.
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
        
        $this->assertCanEditPeopleOn($criminalCase);

        // Get necessary data for dropdowns
        $cases = $this->criminalCaseRepository->pluck();
        $islands = $this->islandRepository->pluck();
        $councils = $this->userRepository->pluck();
        
        // If lawyer is assigned to case, pre-select them
        $preSelectedLawyer = $criminalCase->lawyer_id ?? null;
        
        return view('oag.victim.create', [
            'islands' => $islands,
            'councils' => $councils,
            'cases' => $cases,
            'selected_case_id' => $id,
            'selected_lawyer_id' => $preSelectedLawyer,
            'case' => $criminalCase,
            // Who is already on the case, so the steps show progress.
            'existingVictims' => $criminalCase->victims()->orderBy('id')->get(),
            'existingAccused' => $criminalCase->accused()->orderBy('id')->get(),
        ]);
    }

    /**
     * Store a newly created victim in storage.
     *
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    /**
 * Store a newly created victim in storage.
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
        'first_name' => 'required|string|max:255',
        'last_name' => 'required|string|max:255',
        'address' => 'nullable|string',
        'contact' => 'nullable|string|max:255',
        'phone' => 'nullable|string|max:20',
        'gender' => 'required|in:Male,Female,Other',
        'date_of_birth' => array_filter(['bail', 'required', 'date', 'before_or_equal:' . now('Pacific/Tarawa')->toDateString(), $chosenCase?->dateOfBirthRule()]),
        'island_id' => 'required|exists:islands,id',
    ];

    // Some files have no victim (e.g. a drug or public-order offence): the
    // Registry finishes registration without adding anyone.
    if ($request->boolean('no_victims')) {
        $caseId = (int) $request->validate(['case_id' => 'required|exists:cases,id'])['case_id'];

        return redirect()->route('crime.criminalCase.show', $caseId)
            ->with('success', 'Registration is complete, with no victims recorded; the DPP will allocate the case to a lawyer.');
    }

    // Several victims can be added at once (victims[0][first_name], ...);
    // a single person in flat fields is still accepted.
    if ($request->has('victims')) {
        $rules = ['case_id' => 'required|exists:cases,id', 'victims' => 'required|array|min:1|max:30'];
        foreach ($personRules as $field => $rule) {
            $rules["victims.*.$field"] = $rule;
        }
        $names = [];
        foreach (array_keys((array) $request->input('victims', [])) as $n => $key) {
            foreach (['first_name' => 'first name', 'last_name' => 'last name', 'gender' => 'gender', 'date_of_birth' => 'date of birth',
                      'address' => 'address', 'contact' => 'contact', 'phone' => 'phone', 'island_id' => 'home island'] as $field => $label) {
                $names["victims.$key.$field"] = 'Victim ' . ($n + 1) . ' — ' . $label;
            }
        }
        $data = $request->validate($rules, [], $names);
        $people = array_values($data['victims']);
    } else {
        $data = $request->validate(['case_id' => 'required|exists:cases,id'] + $personRules);
        $people = [array_intersect_key($data, $personRules)];
    }

    $caseId = (int) $data['case_id'];
    $case = \App\Models\OAG\Crime\CriminalCase::findOrFail($caseId);
    \Illuminate\Support\Facades\DB::transaction(function () use ($people, $caseId, $case) {
        foreach ($people as $person) {
            // Age and age group at the time of the incident, fixed - not
            // counted to today.
            [$age, $ageGroup] = $this->deriveAgeFields($person['date_of_birth'], $case);
            $this->victimRepository->create($person + [
                'case_id' => $caseId,
                'age' => $age,
                'age_group' => $ageGroup,
                'created_by' => auth()->id(),
                'updated_by' => null,
            ]);
        }
    });

    $list = collect($people)->map(fn ($p) => trim($p['first_name'] . ' ' . $p['last_name']))->implode(', ');
    $saved = count($people) === 1 ? "Victim $list added." : count($people) . " victims added: $list.";

    if ($request->input('add_another_victim') == 1) {
        return redirect()->route('crime.criminalCase.createVictim', $caseId)->with('success', "$saved Add another victim.");
    }

    return redirect()->route('crime.criminalCase.show', $caseId)
        ->with('success', $case->status === 'pending'
            ? "$saved Registration is complete; the DPP will allocate the case to a lawyer."
            : $saved);
}

    /**
     * Display the specified victim.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function show($id)
    {
        $victim = $this->victimRepository->getById($id);
        
        if (!$victim) {
            return redirect()->route('crime.victim.index')
                ->with('error', 'Victim not found');
        }
        
        $islands = $this->islandRepository->pluck();
        $councils = $this->userRepository->pluck();
        $cases = $this->criminalCaseRepository->pluck();

        return view('oag.victim.show', [
            'cases' => $cases,
            'islands' => $islands, 
            'councils' => $councils,
            'victim' => $victim
        ]);
    }

    /**
     * Show the form for editing the specified victim.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\View\View
     */
    public function edit($id)
    {
        $victim = $this->victimRepository->getById($id);
        
        if (!$victim) {
            return redirect()->route('crime.victim.index')
                ->with('error', 'Victim not found');
        }

        $this->assertCanEditPeopleOn(\App\Models\OAG\Crime\CriminalCase::findOrFail($victim->case_id));

        $cases = $this->criminalCaseRepository->pluck();
        $islands = $this->islandRepository->pluck();
        
        // Format date for HTML date input
        if ($victim->date_of_birth) {
            $victim->date_of_birth = date('Y-m-d', strtotime($victim->date_of_birth));
        }
        
        return view('oag.victim.edit', [
            'victim' => $victim,
            'islands' => $islands,
            'cases' => $cases
        ]);
    }

    /**
     * Update the specified victim in storage.
     *
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        // Verify victim exists
        $victim = $this->victimRepository->getById($id);
        
        if (!$victim) {
            return redirect()->route('crime.victim.index')
                ->with('error', 'Victim not found');
        }
        
        $this->assertCanEditPeopleOn(\App\Models\OAG\Crime\CriminalCase::findOrFail($victim->case_id));

        $data = $request->validate([
            'case_id' => 'required|exists:cases,id',
            'island_id' => 'required|exists:islands,id',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'gender' => 'required|in:Male,Female,Other',
            'date_of_birth' => array_filter(['bail', 'required', 'date', \App\Models\OAG\Crime\CriminalCase::find((int) $request->input('case_id'))?->dateOfBirthRule()]),
        ]);

        // Moving the person to another case needs the right to edit that one too.
        $case = \App\Models\OAG\Crime\CriminalCase::findOrFail($data['case_id']);
        $this->assertCanEditPeopleOn($case);

        // Keep age/age_group in sync in case date_of_birth was changed.
        [$data['age'], $data['age_group']] = $this->deriveAgeFields($data['date_of_birth'], $case);

        $data['updated_by'] = auth()->id();

        $updated = $this->victimRepository->update($id, $data);

        if (!$updated) {
            return redirect()->back()
                ->with('error', 'Failed to update victim');
        }

        return redirect()->route('crime.victim.index')
            ->with('success', 'Victim updated successfully.');
    }

    /**
     * Derive [age, age_group] from a date of birth — age_group brackets are
     * checked in ascending order so the narrowest threshold a person's age
     * satisfies wins (e.g. a 10-year-old is "Under 13", not "Under 15").
     *
     * @param string $dateOfBirth
     * @return array{0: string, 1: string}
     */
    private function deriveAgeFields(string $dateOfBirth, \App\Models\OAG\Crime\CriminalCase $case): array
    {
        $age = $case->ageAtCase($dateOfBirth);

        $ageGroup = match (true) {
            $age < 13 => 'Under 13',
            $age < 15 => 'Under 15',
            $age < 18 => 'Under 18',
            default => 'Above 18',
        };

        return [(string) $age, $ageGroup];
    }

    /**
     * Remove the specified victim from storage.
     *
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function destroy($id)
    {
        if ($person = $this->victimRepository->getById($id)) {
            $this->assertCanEditPeopleOn(\App\Models\OAG\Crime\CriminalCase::findOrFail($person->case_id));
        }

        $deleted = $this->victimRepository->deleteById($id);

        if (!$deleted) {
            if (request()->expectsJson()) {
                return response()->json(['message' => 'Victim not found or failed to delete'], Response::HTTP_NOT_FOUND);
            }
            
            return redirect()->route('crime.victim.index')
                ->with('error', 'Victim not found or failed to delete');
        }

        if (request()->expectsJson()) {
            return response()->json(['message' => 'Victim deleted successfully']);
        }
        
        return redirect()->route('crime.victim.index')
            ->with('success', 'Victim deleted successfully.');
    }
}
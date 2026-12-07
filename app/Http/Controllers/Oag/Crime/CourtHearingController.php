<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CriminalCase;
use App\Repositories\Oag\Crime\CourtHearingRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use DataTables;

class CourtHearingController extends Controller
{
    protected $courtHearingRepository;
    protected $criminalCaseRepository;

    public function __construct(CourtHearingRepository $courtHearingRepository, CriminalCaseRepository $criminalCaseRepository)
    {
        $this->courtHearingRepository = $courtHearingRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
    }

    /**
     * A hearing recorded before the type dropdown existed may keep its own
     * wording ($currentType) when it is edited.
     */
    private function rules(?string $currentType = null): array
    {
        $types = array_filter([...array_keys(CourtHearing::TYPES), $currentType]);

        return [
            'case_id' => 'required|exists:cases,id',
            'hearing_date' => 'required|date',
            'hearing_type' => ['required', 'string', 'max:255', Rule::in($types)],
            'hearing_notes' => 'nullable|string',
            'is_completed' => 'boolean',
            'has_verdict' => 'boolean',
            'verdict' => 'nullable|in:guilty,not_guilty,dismissed,withdrawn,other',
            'verdict_details' => 'nullable|string',
            'verdict_date' => 'nullable|date',
            'sentencing_details' => 'nullable|string',
        ];
    }

    private function assertCanManage(?CriminalCase $case): void
    {
        abort_unless(CourtHearing::canBeManagedBy(auth()->user(), $case?->lawyer_id), 403,
            'Only the assigned lawyer or the DPP can change court hearings.');
    }

    /** Cases the user may record hearings for: all for the DPP, their own for a lawyer. */
    private function selectableCases()
    {
        $user = auth()->user();

        return $user->hasAnyRole(['dpp', 'super_admin'])
            ? $this->criminalCaseRepository->pluck()
            : CriminalCase::where('lawyer_id', $user->id)->pluck('case_name', 'id');
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->courtHearingRepository->getForDataTable($search, '', 'asc', false, (string) $request->input('filter', ''));
        $user = $request->user();

        return DataTables::of($query)
            ->addColumn('can_manage', fn ($row) => CourtHearing::canBeManagedBy($user, data_get($row, 'case_lawyer_id')))
            ->make(true);
    }

    public function index(Request $request)
    {
        // ?filter=upcoming_ptc opens the list already filtered.
        $filter = in_array($request->query('filter'), ['upcoming', 'upcoming_ptc', 'ptc'], true) ? $request->query('filter') : '';

        return view('oag.court_hearing.index', compact('filter'));
    }

    public function create()
    {
        abort_unless(auth()->user()->hasAnyRole(['user', 'dpp', 'super_admin']), 403);

        $cases = $this->selectableCases();
        return view('oag.court_hearing.create', compact('cases'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $this->assertCanManage(CriminalCase::find($data['case_id']));

        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;
        
        $this->courtHearingRepository->create($data);
        
        return redirect()->route('crime.court-hearings.index')->with('success', 'Court hearing created successfully.');
    }

    public function show($id)
    {
        $hearing = $this->courtHearingRepository->getById($id);
        if (!$hearing) {
            return response()->json(['message' => 'Court hearing not found'], Response::HTTP_NOT_FOUND);
        }
        return view('oag.court_hearing.show', compact('hearing'));
    }

    public function edit($id)
    {
        $hearing = $this->courtHearingRepository->getById($id);
        if (!$hearing) {
            return redirect()->route('crime.court-hearings.index')->with('error', 'Court hearing not found.');
        }
        $this->assertCanManage($hearing->case);

        $cases = $this->selectableCases();
        return view('oag.court_hearing.edit', compact('hearing', 'cases'));
    }

    public function update(Request $request, $id)
    {
        $hearing = $this->courtHearingRepository->getById($id);
        if (!$hearing) {
            return redirect()->route('crime.court-hearings.index')->with('error', 'Court hearing not found.');
        }

        $this->assertCanManage($hearing->case);

        $data = $request->validate($this->rules($hearing->hearing_type));

        // The hearing may be moved to another case: that one must be theirs too.
        if ((int) $data['case_id'] !== (int) $hearing->case_id) {
            $this->assertCanManage(CriminalCase::find($data['case_id']));
        }

        $data['updated_by'] = auth()->id();
        
        $this->courtHearingRepository->update($id, $data);
        
        return redirect()->route('crime.court-hearings.index')->with('success', 'Court hearing updated successfully.');
    }

    public function destroy($id)
    {
        // The list submits a normal form, so answer with a page, not JSON.
        $hearing = $this->courtHearingRepository->getById($id);
        if (!$hearing) {
            return redirect()->route('crime.court-hearings.index')->with('error', 'Court hearing not found.');
        }
        $this->assertCanManage($hearing->case);
        $hearing->delete();

        return redirect()->route('crime.court-hearings.index')->with('success', 'Court hearing deleted successfully.');
    }
}

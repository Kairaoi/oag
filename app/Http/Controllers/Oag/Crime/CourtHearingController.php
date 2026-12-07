<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CriminalCase;
use App\Repositories\Oag\Crime\CourtHearingRepository;
use App\Support\CrimeAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CourtHearingController extends Controller
{
    protected $courtHearingRepository;

    public function __construct(CourtHearingRepository $courtHearingRepository)
    {
        $this->courtHearingRepository = $courtHearingRepository;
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

    /**
     * Cases the user may record hearings for: all for the DPP, their own for a
     * lawyer. Closed ones are left out, except the case being worked on.
     */
    private function selectableCases($currentId)
    {
        $user = auth()->user();

        return CriminalCase::where(fn ($q) => $q->where('status', '!=', 'closed')->orWhere('id', $currentId))
            ->when(! $user->hasAnyRole(['dpp', 'super_admin']), fn ($q) => $q->where('lawyer_id', $user->id))
            ->orderBy('case_name')->orderBy('id')->get(['id', 'case_name', 'case_file_number'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->case_name . ($c->case_file_number ? ' (' . $c->case_file_number . ')' : '')]);
    }

    /** A hearing still to come cannot be completed. */
    private function assertNotCompletedEarly(array $data, bool $completed): void
    {
        if ($completed && \Carbon\Carbon::parse($data['hearing_date'])->toDateString() > now('Pacific/Tarawa')->toDateString()) {
            throw ValidationException::withMessages(['hearing_date' => 'A completed hearing cannot have a date in the future. For a new date, add the next hearing instead.']);
        }
    }

    /** Hearings still needing a result first, then the next ones, then past ones. */
    public function index(Request $request)
    {
        // ?filter=upcoming_ptc opens the list already filtered.
        $filter = in_array($request->query('filter'), ['needed', 'upcoming', 'upcoming_ptc', 'ptc'], true) ? $request->query('filter') : '';

        $groups = CrimeAccess::limit(CourtHearing::with('case.lawyer'), 'court_hearings.case_id')
            ->orderBy('hearing_date')->orderBy('id')->get()
            ->groupBy(fn ($h) => in_array($h->state(), ['needed', 'upcoming'], true) ? $h->state() : 'past');
        $hearings = collect($groups->get('needed'))->concat($groups->get('upcoming', []))->concat(collect($groups->get('past'))->reverse());

        return view('oag.court_hearing.index', compact('filter', 'hearings'));
    }

    public function create(Request $request)
    {
        abort_unless(auth()->user()->hasAnyRole(['user', 'dpp', 'super_admin']), 403);

        $cases = $this->selectableCases(old('case_id', $request->query('case_id')));
        return view('oag.court_hearing.create', compact('cases'));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $this->assertCanManage(CriminalCase::find($data['case_id']));

        $this->assertNotCompletedEarly($data, (bool) ($data['is_completed'] ?? false));
        // A PTC from a court notice is already in the list.
        if (CourtHearing::where('case_id', $data['case_id'])->where('hearing_type', $data['hearing_type'])->whereDate('hearing_date', $data['hearing_date'])->exists()) {
            throw ValidationException::withMessages(['hearing_date' => 'This case already has a hearing of this type on that date.']);
        }

        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;
        
        $hearing = $this->courtHearingRepository->create($data);

        return redirect()->route('crime.court-hearings.show', $hearing->id)->with('success', 'Hearing added.');
    }

    public function show($id)
    {
        $hearing = $this->courtHearingRepository->getById($id);
        if (!$hearing) {
            return response()->json(['message' => 'Court hearing not found'], Response::HTTP_NOT_FOUND);
        }
        return view('oag.court_hearing.show', compact('hearing'));
    }

    /** The lawyer (or DPP) says what happened, which completes the hearing. */
    public function recordResult(Request $request, $id)
    {
        $data = $request->validate(['result' => 'required|string|max:5000'], ['result.required' => 'Write what happened at the hearing.']);

        $hearing = DB::transaction(function () use ($id, $data) {
            $hearing = CourtHearing::lockForUpdate()->findOrFail($id);
            $this->assertCanManage($hearing->case);
            if (! $hearing->canRecordResult(auth()->user())) {
                throw ValidationException::withMessages(['result' => $hearing->is_completed
                    ? 'This hearing is already completed. Use Edit to change its notes.'
                    : 'This hearing has not taken place yet.']);
            }
            // Added below the notes, which may hold the court's own notice.
            $hearing->update([
                'hearing_notes' => ltrim($hearing->hearing_notes . "\n\nWhat happened (recorded " . now('Pacific/Tarawa')->format('j M Y') . "):\n" . $data['result']),
                'is_completed' => true,
                'updated_by' => auth()->id(),
            ]);

            return $hearing;
        });

        return redirect()->route('crime.court-hearings.show', $hearing->id)
            ->with('success', 'Saved. If the court gave another date, add the next hearing now.');
    }

    public function edit($id)
    {
        $hearing = $this->courtHearingRepository->getById($id);
        if (!$hearing) {
            return redirect()->route('crime.court-hearings.index')->with('error', 'Court hearing not found.');
        }
        $this->assertCanManage($hearing->case);

        $cases = $this->selectableCases($hearing->case_id);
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

        $this->assertNotCompletedEarly($data, (bool) ($data['is_completed'] ?? $hearing->is_completed));

        $data['updated_by'] = auth()->id();
        
        // The form only sends the verdict of hearings that already hold one.
        if (array_key_exists('verdict', $data)) {
            $data['has_verdict'] = ! empty($data['verdict']);
        }
        $this->courtHearingRepository->update($id, $data);

        return redirect()->route('crime.court-hearings.show', $id)->with('success', 'Hearing updated.');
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

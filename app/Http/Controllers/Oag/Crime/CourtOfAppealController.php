<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use Illuminate\Http\Request;
use App\Models\OAG\Crime\CourtOfAppeal;
use App\Support\NewTrial;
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
        $appeals = \App\Support\CrimeAccess::limit(CourtOfAppeal::with('case'), 'court_of_appeals.case_id')
            ->orderByRaw('judgment_delivered_date IS NOT NULL')->orderByDesc('appeal_filing_date')->orderByDesc('id')->get();

        return view('oag.crime.court_of_appeals.index', compact('appeals'));
    }

    public function create($caseId = null)
    {
        abort_unless(auth()->user()->can('RecordCourtOfAppeal:Case'), 403);

        $case = null;
        $priorAppeal = null;
        $courtCase = null;
        $appellant = null;
        if ($caseId) {
            $case = $this->criminalCaseRepository->getById($caseId);

            if (!$case) {
                return redirect()->route('crime.criminalCase.index')->with('error', 'Criminal Case not found.');
            }

            $this->assertCaseIsActionable($case);
            $case->loadMissing(['accused', 'lawyer']);
            // What is being taken to the Court of Appeal: the latest appeal
            // decision, or else the court's judgment.
            $priorAppeal = \App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $case->id)->orderByDesc('id')->first();
            $courtCase = \App\Models\OAG\Crime\CourtCase::currentRound()->where('case_id', $case->id)
                ->orderByDesc('judgment_delivered_date')->orderByDesc('id')->first();
            // Straight from the judgment, only a cleared party can appeal.
            if (! $priorAppeal) {
                $republic = $this->hasAgConfirmedGroundsForAppeal($case->id);
                $accused = $this->hasAllocatedAppealNotice($case->id);
                $appellant = $republic === $accused ? null : ($accused ? 'defendant' : 'court');
            }
        }

        $cases = $this->criminalCaseRepository->pluck();
        return view('oag.crime.court_of_appeals.create', compact('cases', 'caseId', 'case', 'priorAppeal', 'courtCase', 'appellant'));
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
            $appeal = NewTrial::saving((int) $case->id, null, fn () => $this->courtOfAppealRepository->create($validated));
            Log::info('Court of Appeal created:', $appeal->toArray());

            return redirect()->route('crime.courtOfAppeal.show', $appeal->id)->with('success', 'Court of Appeal case recorded.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error creating court of appeal: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Failed to create court of appeal record.');
        }
    }

    public function show($id)
    {
        $appeal = $this->courtOfAppealRepository->getById($id);
        abort_if(!$appeal, 404);
        $appeal->load(['case.accused', 'case.lawyer', 'creator', 'updater']);
        // The earlier stages this record follows on from.
        $priorAppeal = \App\Models\OAG\Crime\AppealDetail::where('retrial_id', $appeal->retrial_id)->where('case_id', $appeal->case_id)->orderByDesc('id')->first();
        $courtCase = \App\Models\OAG\Crime\CourtCase::where('retrial_id', $appeal->retrial_id)->where('case_id', $appeal->case_id)
            ->orderByDesc('judgment_delivered_date')->orderByDesc('id')->first();

        return view('oag.crime.court_of_appeals.show', compact('appeal', 'priorAppeal', 'courtCase'));
    }

    public function edit($id)
    {
        $appeal = $this->courtOfAppealRepository->getById($id);
        abort_if(!$appeal, 404);
        abort_unless($appeal->canBeEditedBy(auth()->user()), 403, 'Only the lawyer on this case (or the DPP) can edit its Court of Appeal record.');
        $cases = $this->criminalCaseRepository->pluck();

        return view('oag.crime.court_of_appeals.edit', compact('appeal', 'cases'));
    }

    public function update(\App\Http\Requests\Oag\Crime\CourtOfAppealUpdateRequest $request, $id)
    {
        $validated = $request->validated();

        $validated['updated_by'] = Auth::id();

        try {
            $record = CourtOfAppeal::findOrFail($id);
            NewTrial::saving((int) $record->case_id, $record, fn () => $this->courtOfAppealRepository->update($id, $validated));
            if ($due = \App\Support\AppealResult::findingsDue((int) $record->case_id)) {
                return redirect()->route('crime.appeal-assessments.outcome.edit', $due->id)->with('success', 'Result saved. Now record what the court decided on each ground.');
            }
            return redirect()->route('crime.courtOfAppeal.show', $id)->with('success', 'Court of Appeal record updated.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error updating court of appeal: ' . $e->getMessage());
            return back()->with('error', 'Failed to update record.');
        }
    }

    public function destroy($id)
    {
        $appeal = $this->courtOfAppealRepository->getById($id);
        abort_if(!$appeal, 404);
        abort_unless($appeal->canBeDeletedBy(auth()->user()), 403, 'Only the DPP can delete a Court of Appeal record.');
        abort_if($appeal->court_outcome === NewTrial::OUTCOME, 403, 'This record ordered a new trial. Change its result first.');

        try {
            $this->courtOfAppealRepository->deleteById($id);
            return response()->json(['message' => 'Record deleted successfully.']);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to delete record.'], 500);
        }
    }
}

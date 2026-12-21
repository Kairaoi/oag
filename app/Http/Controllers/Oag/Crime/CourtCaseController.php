<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CourtCaseRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use App\Repositories\Oag\Crime\UserRepository;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Support\NewTrial;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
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
        abort_unless(\App\Support\CrimeAccess::allowed(auth()->user()), 403);

        return view('oag.court_cases.index', [
            'ownOnly' => $this->seesOwnOnly(auth()->user()),
        ]);
    }

    public function getDataTables(Request $request)
    {
        $user = auth()->user();
        abort_unless(\App\Support\CrimeAccess::allowed($user), 403);

        $search = $request->input('search.value', '');
        $rows = $this->courtCaseRepository->getForDataTable($search);
        if ($this->seesOwnOnly($user)) {
            $rows = $rows->filter(fn ($r) => (int) $r->lawyer_id === (int) $user->id)->values();
        }

        $canDelete = $user->can('Delete:Case');
        $canEditAny = $user->hasAnyRole(['dpp', 'super_admin']);
        $newTrials = CourtCase::whereNotNull('retrial_id')->pluck('retrial_id')->flip();
        $rows = $rows->map(function ($r) use ($user, $canDelete, $canEditAny, $newTrials) {
            $r->verdict_label = $r->verdict ? (CourtCase::VERDICTS[$r->verdict] ?? $r->verdict) : null;
            $r->outcome_label = $r->court_outcome ? (CourtCase::OUTCOMES[$r->court_outcome] ?? $r->court_outcome) : null;
            $r->can_edit = $canEditAny || ($user->can('RecordCourtCase:Case') && ($r->lawyer_id === null || (int) $r->lawyer_id === (int) $user->id));
            $r->can_delete = $canDelete && ! $newTrials->has($r->id);
            return $r;
        });

        return DataTables::of($rows)->make(true);
    }

    /** A lawyer (without DPP/admin oversight) works only on their own cases. */
    private function seesOwnOnly($user): bool
    {
        return \App\Support\CrimeAccess::ownOnly($user);
    }

    private function findViewable($id): CourtCase
    {
        $user = auth()->user();
        abort_unless(\App\Support\CrimeAccess::allowed($user), 403);
        $courtCase = $this->courtCaseRepository->getById($id);
        abort_if(!$courtCase, 404, 'Court case not found.');
        if ($this->seesOwnOnly($user)) {
            $lawyerId = $courtCase->case?->lawyer_id;
            abort_unless($lawyerId === null || (int) $lawyerId === (int) $user->id, 403, 'This court case belongs to another lawyer\'s case.');
        }

        return $courtCase;
    }

    public function create($id)
    {
        abort_unless(auth()->user()->can('RecordCourtCase:Case'), 403);

        $case = $this->criminalCaseRepository->getById($id);
        abort_if(!$case, 404);
        $this->assertCanActOnCase($case, auth()->user());
        $this->assertCaseIsDispatched($case);
        if ($existing = CourtCase::currentRound()->where('case_id', $case->id)->first()) {
            return $this->alreadyRecorded($existing);
        }
        $case->load(['accused', 'offences', 'lawyer']);

        // Charge File Dated is the same date the Law Clerk filed the signed
        // charge in Court — default it from that record instead of asking
        // the lawyer to re-enter a fact already on file.
        $dispatch = $this->registryDispatchRepository->getByCaseId($case->id)->first();
        $chargeFileDated = $dispatch?->date_dispatched;

        return view('oag.court_cases.create', compact('case', 'chargeFileDated'));
    }

    /**
     * Keep the prosecution outcome true to the verdict. The form disables the
     * outcome when the verdict decides it (Guilty, Not guilty, Dismissed), so a
     * disabled select is never submitted — the server is the one authority:
     * fill the implied outcome, clear it when there is no verdict, and trust the
     * form only for Withdrawn or Other, where the recorder chooses.
     */
    private function outcomeFromVerdict(array $data): array
    {
        if (! array_key_exists('verdict', $data)) {
            return $data;
        }

        $verdict = $data['verdict'] ?: null;
        if (! $verdict) {
            $data['court_outcome'] = null;
        } elseif ($implied = CourtCase::impliedOutcome($verdict)) {
            $data['court_outcome'] = $implied;
        }

        return $data;
    }

    public function store(\App\Http\Requests\Oag\Crime\CourtCaseStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        $data = $request->validated();
        $data = $this->outcomeFromVerdict($data);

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

        // One court record per case. The lock makes a second click wait for
        // the first, and then find its record.
        [$courtCase, $created] = DB::transaction(function () use ($case, $data) {
            CriminalCase::whereKey($case->id)->lockForUpdate()->first();
            $existing = CourtCase::currentRound()->where('case_id', $case->id)->lockForUpdate()->first();

            return $existing ? [$existing, false] : [CourtCase::create($data), true];
        });
        if (! $created) {
            return $this->alreadyRecorded($courtCase);
        }
        \App\Support\AppealResult::announceVerdict($courtCase, null);

        return redirect()->route('crime.court-cases.show', $courtCase->id)
            ->with('success', 'Court case saved.' . ($courtCase->judgment_delivered_date ? '' : ' When the judgment is delivered, add it here with Edit.'));
    }

    private function alreadyRecorded(CourtCase $courtCase)
    {
        return redirect()->route('crime.court-cases.show', $courtCase->id)
            ->with('error', 'This case already has a court record. Use Edit to change it.');
    }

    public function show($id)
    {
        $courtCase = $this->findViewable($id);
        $courtCase->load(['case.lawyer', 'case.accused', 'case.island', 'createdBy', 'updatedBy', 'appealAssessment']);

        $order = NewTrial::orderedBy($courtCase);
        $showDeadline = $courtCase->case?->status === 'accepted' && $this->judgmentStillAppealable($courtCase->case)?->is($courtCase);

        return view('oag.court_cases.show', compact('courtCase', 'order', 'showDeadline'));
    }

    public function edit($id)
    {
        $courtCase = $this->findViewable($id);
        abort_unless($courtCase->canBeEditedBy(auth()->user()), 403, 'Only the lawyer on this case (or the DPP) can edit its court record.');
        $courtCase->load('case');

        return view('oag.court_cases.edit', compact('courtCase'));
    }

    public function update(\App\Http\Requests\Oag\Crime\CourtCaseUpdateRequest $request, $id)
    {
        $courtCase = $this->findViewable($id);
        abort_unless($courtCase->canBeEditedBy(auth()->user()), 403, 'Only the lawyer on this case (or the DPP) can edit its court record.');

        $data = $request->validated();
        $data = $this->outcomeFromVerdict($data);
        $order = NewTrial::orderedBy($courtCase);
        if ($order && ! empty($data['judgment_delivered_date']) && $data['judgment_delivered_date'] < \Carbon\Carbon::parse($order->judgment_delivered_date)->toDateString()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['judgment_delivered_date' => 'The judgment date cannot be before the new trial was ordered.']);
        }
        // A court case stays with the criminal case it was recorded for.
        $data['case_id'] = $courtCase->case_id;
        $data['updated_by'] = auth()->id();

        $before = $courtCase->judgment_delivered_date ? $courtCase->verdict : null;
        $this->courtCaseRepository->update($id, $data);
        \App\Support\AppealResult::announceVerdict($courtCase->fresh(), $before);

        return redirect()->route('crime.court-cases.show', $id)
            ->with('success', 'Court case updated.');
    }

    public function destroy($id)
    {
        $courtCase = $this->findViewable($id);
        abort_unless($courtCase->canBeDeletedBy(auth()->user()), 403, 'Only the DPP can delete a court case.');
        abort_if(NewTrial::orderedBy($courtCase) !== null, 403, 'This is a new trial ordered on appeal. If it was recorded by mistake, change the result of the appeal.');

        $this->courtCaseRepository->deleteById($id);

        return redirect()->route('crime.court-cases.index')
            ->with('success', 'Court case deleted.');
    }
}

<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CourtNotice;
use App\Repositories\Oag\Crime\CourtNoticeRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use Illuminate\Http\Request;
use DataTables;

/**
 * Digitizes the pigeon-hole chain: a court notice (PTC date, hearing
 * notice, etc.) is left at OAG's pigeon hole at the High Court, the driver
 * collects it and brings it to the Registry, and the Registry hands it on
 * to the case's responsible lawyer. This controller records that last two
 * legs — receipt by the Registry, then handoff to the lawyer.
 */
class CourtNoticeController extends Controller
{
    protected $courtNoticeRepository;
    protected $criminalCaseRepository;
    protected $registryDispatchRepository;

    public function __construct(
        CourtNoticeRepository $courtNoticeRepository,
        CriminalCaseRepository $criminalCaseRepository,
        RegistryDispatchRepository $registryDispatchRepository
    ) {
        $this->courtNoticeRepository = $courtNoticeRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
        $this->registryDispatchRepository = $registryDispatchRepository;
    }

    public function index()
    {
        return view('oag.crime.court_notices.index');
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->courtNoticeRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    /**
     * A notice can only be logged for a case that's already been filed in
     * Court — nothing to receive a PTC/hearing notice about before that.
     */
    public function create($caseId)
    {
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $case = $this->criminalCaseRepository->getById($caseId);
        abort_if(!$case, 404);

        abort_unless(
            $this->registryDispatchRepository->hasDispatch($case->id),
            403,
            'This case has not yet been filed in Court.'
        );

        return view('oag.crime.court_notices.create', compact('case'));
    }

    public function store(\App\Http\Requests\Oag\Crime\CourtNoticeStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        $data = $request->validated();
        $hearingType = \Illuminate\Support\Arr::pull($data, 'hearing_type', CourtHearing::TYPE_PTC);
        $data['received_by'] = auth()->id();
        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;

        $notice = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $hearingType) {
            $notice = $this->courtNoticeRepository->create($data);
            $this->recordHearing($notice, $hearingType);

            return $notice;
        });

        $message = 'Court notice saved.';
        if ($notice->hearing_date) {
            $message .= ' The ' . ($hearingType === CourtHearing::TYPE_PTC ? 'PTC' : 'hearing') . ' on ' . $notice->hearing_date->format('j M Y') . ' is now in Court Hearings.';
        }

        return redirect()->route('crime.court-notices.show', $notice->id)->with('success', $message);
    }

    /** Put the court date in the hearings list, unless the lawyer already added it. */
    private function recordHearing(CourtNotice $notice, string $type): void
    {
        if (!$notice->hearing_date) {
            return;
        }

        $hearing = ['case_id' => $notice->case_id, 'hearing_type' => $type];
        if (CourtHearing::where($hearing)->whereDate('hearing_date', $notice->hearing_date)->exists()) {
            return;
        }

        CourtHearing::create($hearing + [
            'hearing_date' => $notice->hearing_date,
            'hearing_notes' => $notice->notice_details,
            'created_by' => $notice->created_by,
        ]);
    }

    public function show($id)
    {
        $user = auth()->user();
        abort_unless($user->hasAnyRole(['registrar', 'dpp', 'ag', 'user', 'super_admin']), 403);

        $notice = $this->courtNoticeRepository->getById($id);
        abort_if(!$notice, 404);

        $notice->load(['case.lawyer', 'case.accused', 'receivedBy', 'givenToLawyerBy']);

        // A lawyer (without oversight) sees notices on their own cases only.
        if (\App\Support\CrimeAccess::ownOnly($user)) {
            $lawyerId = $notice->case?->lawyer_id;
            abort_unless($lawyerId === null || (int) $lawyerId === (int) $user->id, 403);
        }

        // The rest of the case's notices, and where it stands in court.
        $otherNotices = \App\Models\OAG\Crime\CourtNotice::where('case_id', $notice->case_id)
            ->whereKeyNot($notice->id)->orderByDesc('received_at')->get();
        $courtCase = \App\Models\OAG\Crime\CourtCase::where('case_id', $notice->case_id)->orderByDesc('id')->first();

        // Postponed? The old PTC stays "upcoming" until someone completes it.
        $otherPtcs = $notice->hearing_date && $notice->notice_type === 'PTC'
            ? CourtHearing::where('case_id', $notice->case_id)->where('hearing_type', CourtHearing::TYPE_PTC)
                ->upcoming()->whereDate('hearing_date', '!=', $notice->hearing_date)->orderBy('hearing_date')->get()
            : collect();

        return view('oag.crime.court_notices.show', compact('notice', 'otherNotices', 'courtCase', 'otherPtcs'));
    }

    public function givenToLawyer($id)
    {
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $notice = $this->courtNoticeRepository->getById($id);
        abort_if(!$notice, 404);

        abort_if($notice->given_to_lawyer_at !== null, 403, 'This notice has already been recorded as given to the lawyer.');

        $updated = $this->courtNoticeRepository->update($id, [
            'given_to_lawyer_at' => now(),
            'given_to_lawyer_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->notifyCourtNoticeGivenToLawyer($updated);

        return redirect()->route('crime.court-notices.show', $id)
            ->with('success', 'Notice recorded as given to the lawyer.');
    }

    private function notifyCourtNoticeGivenToLawyer(\App\Models\OAG\Crime\CourtNotice $notice): void
    {
        $notice->loadMissing('case.lawyer');
        $lawyer = $notice->case?->lawyer;

        if (!$lawyer) {
            return;
        }

        try {
            $lawyer->notify(new \App\Notifications\CourtNoticeGivenToLawyer($notice));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Court-notice-given-to-lawyer notification failed', [
                'recipient_id' => $lawyer->id,
                'notice_id' => $notice->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

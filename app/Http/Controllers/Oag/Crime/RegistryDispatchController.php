<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use App\Repositories\Oag\Crime\AgReviewRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use DataTables;

class RegistryDispatchController extends Controller
{
    use AuthorizesCriminalCase;

    protected $registryDispatchRepository;
    protected $agReviewRepository;
    protected $criminalCaseRepository;

    public function __construct(
        RegistryDispatchRepository $registryDispatchRepository,
        AgReviewRepository $agReviewRepository,
        CriminalCaseRepository $criminalCaseRepository
    ) {
        $this->registryDispatchRepository = $registryDispatchRepository;
        $this->agReviewRepository = $agReviewRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
    }

    public function index()
    {
        return view('oag.crime.registry_dispatches.index');
    }

    public function getDataTables(Request $request)
    {
        $search = $request->input('search.value', '');
        $query = $this->registryDispatchRepository->getForDataTable($search);
        return DataTables::of($query)->make(true);
    }

    /**
     * A case can only be dispatched once the AG has approved it, and only
     * once — a second dispatch on top of an existing one would be a
     * duplicate filing to the Registry.
     */
    private function assertReadyForDispatch($case): void
    {
        $latestAgReview = $this->agReviewRepository->getLatestForCase($case->id);
        abort_unless(
            $latestAgReview && $latestAgReview->stage() === \App\Models\OAG\Crime\AgReview::STATUS_APPROVED,
            403,
            'This case must be approved by the AG before it can be dispatched.'
        );
        abort_unless(
            $latestAgReview->isProsecution(),
            403,
            'The AG approved returning this file to the Police, not filing a charge in court.'
        );

        abort_if(
            $this->registryDispatchRepository->hasDispatch($case->id),
            403,
            'This case has already been dispatched.'
        );
    }

    public function create($id)
    {
        abort_unless(auth()->user()->can('FileCourtCase:Case'), 403);

        $case = $this->criminalCaseRepository->getById($id);
        abort_if(!$case, 404);
        $this->assertCaseIsActionable($case);
        $this->assertReadyForDispatch($case);

        // The approved charge, for the Registry to check before filing it.
        $case->loadMissing(['accused', 'offences', 'lawyer']);
        $agReview = $this->agReviewRepository->getLatestForCase($case->id);
        $agReview?->loadMissing(['signedBy', 'documents']);

        return view('oag.crime.registry_dispatches.create', compact('case', 'agReview'));
    }

    public function store(\App\Http\Requests\Oag\Crime\RegistryDispatchStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        $data = $request->validated();

        $data['dispatched_by'] = auth()->id();
        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;

        $dispatch = $this->registryDispatchRepository->create($data);

        $this->notifyChargeFiledInCourt($case, $dispatch);

        return redirect()->route('crime.registry-dispatches.show', $dispatch->id)
            ->with('success', 'Charge filed in court. Print the filing certificate or share it with the High Court Registry.');
    }

    /**
     * Tells the AG who approved this case, the DPP who submitted it, and the
     * lawyer it's allocated to that the Law Clerk has filed the signed
     * charge in Court — the point where their attention naturally shifts to
     * the case's Court Case record.
     */
    private function notifyChargeFiledInCourt($case, \App\Models\OAG\Crime\RegistryDispatch $dispatch): void
    {
        $agReview = $this->agReviewRepository->getLatestForCase($case->id);

        $recipients = collect([
            $agReview?->updatedBy,   // the AG who recorded the approval
            $agReview?->submittedBy, // the lawyer who submitted the file
            $case->lawyer,           // the allocated lawyer
        ])->filter()->unique('id');

        foreach ($recipients as $recipient) {
            try {
                $recipient->notify(new \App\Notifications\ChargeFiledInCourt($dispatch));
            } catch (\Throwable $e) {
                // Never let a mail failure (e.g. no SMTP server reachable)
                // block the filing itself or stop the remaining recipients
                // from being notified — via() already puts 'database' first
                // so the in-app notification is saved before mail is even
                // attempted, but this catches anything that still escapes.
                \Illuminate\Support\Facades\Log::warning('Charge-filed-in-Court notification failed', [
                    'recipient_id' => $recipient->id,
                    'case_id' => $case->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function show($id)
    {
        $dispatch = $this->registryDispatchRepository->getById($id);
        abort_if(!$dispatch, 404);

        $dispatch->load(['case.lawyer', 'case.accused', 'dispatchedBy']);
        $agReview = $this->agReviewRepository->getLatestForCase($dispatch->case_id);
        $agReview?->loadMissing('signedBy');
        // What has happened since: notices from the court and the court case.
        $notices = \App\Models\OAG\Crime\CourtNotice::where('case_id', $dispatch->case_id)->orderByDesc('received_at')->get();
        $courtCase = \App\Models\OAG\Crime\CourtCase::where('case_id', $dispatch->case_id)->orderByDesc('id')->first();

        return view('oag.crime.registry_dispatches.show', compact('dispatch', 'agReview', 'notices', 'courtCase'));
    }

    /**
     * The other half of the filing loop: the Registry collects the stamped
     * copy of the signed charge back from Court and hands it to the
     * responsible lawyer — recorded as one step since that's how it
     * actually happens in practice.
     */
    public function recordCopyReceived($id)
    {
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $dispatch = $this->registryDispatchRepository->getById($id);
        abort_if(!$dispatch, 404);

        abort_if($dispatch->copy_returned_at !== null, 403, 'The signed charge copy has already been recorded as received.');

        $now = now();
        $updated = $this->registryDispatchRepository->update($id, [
            'copy_returned_at' => $now,
            'given_to_lawyer_at' => $now,
            'updated_by' => auth()->id(),
        ]);

        $this->notifySignedChargeCopyGivenToLawyer($updated);

        return redirect()->back()->with('success', 'Signed charge copy recorded as received and given to the lawyer.');
    }

    private function notifySignedChargeCopyGivenToLawyer(\App\Models\OAG\Crime\RegistryDispatch $dispatch): void
    {
        $lawyer = $dispatch->case?->lawyer;

        if (!$lawyer) {
            return;
        }

        try {
            $lawyer->notify(new \App\Notifications\SignedChargeCopyGivenToLawyer($dispatch));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Signed-charge-copy-given-to-lawyer notification failed', [
                'recipient_id' => $lawyer->id,
                'dispatch_id' => $dispatch->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Printable certificate handed to (or attached to the physical file for)
     * the High Court Registry — the Court isn't a user of this system, so
     * this is the paper-based equivalent of "giving them access" to the
     * dispatch record.
     */
    public function certificate($id)
    {
        $dispatch = $this->registryDispatchRepository->getById($id);
        abort_if(!$dispatch, 404);

        $dispatch->load(['case.island', 'case.lawyer', 'case.accused', 'case.offences', 'dispatchedBy']);
        $agReview = $this->agReviewRepository->getLatestForCase($dispatch->case_id);
        $agReview?->loadMissing(['updatedBy', 'signedBy']);

        $shareUrlExpiresAt = now()->addDays(30);
        $shareUrl = URL::temporarySignedRoute(
            'crime.registry-dispatches.public-certificate',
            $shareUrlExpiresAt,
            ['id' => $dispatch->id]
        );

        return view('oag.crime.registry_dispatches.certificate', compact('dispatch', 'agReview', 'shareUrl', 'shareUrlExpiresAt'));
    }

    /**
     * Unauthenticated counterpart to certificate() — reachable only with a
     * valid signature (see the "signed" middleware on its route), so the
     * High Court Registry (not a user of this system) can open a specific
     * dispatch certificate from a link the Registrar shares with them,
     * without an OAG account. No session, no access to anything else here.
     */
    public function publicCertificate($id)
    {
        $dispatch = $this->registryDispatchRepository->getById($id);
        abort_if(!$dispatch, 404);

        $dispatch->load(['case.island', 'case.lawyer', 'case.accused', 'case.offences', 'dispatchedBy']);
        $agReview = $this->agReviewRepository->getLatestForCase($dispatch->case_id);
        $agReview?->loadMissing(['updatedBy', 'signedBy']);

        return view('oag.crime.registry_dispatches.certificate_public', compact('dispatch', 'agReview'));
    }

    public function destroy($id)
    {
        abort_unless(auth()->user()->can('FileCourtCase:Case'), 403);

        $deleted = $this->registryDispatchRepository->deleteById($id);

        if (!$deleted) {
            return redirect()->route('crime.registry-dispatches.index')
                ->with('error', 'Court filing record not found or could not be deleted.');
        }

        return redirect()->route('crime.registry-dispatches.index')
            ->with('success', 'Court filing record deleted successfully.');
    }
}

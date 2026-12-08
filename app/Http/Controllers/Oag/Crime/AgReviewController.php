<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\AgReviewDocument;
use App\Repositories\Oag\Crime\AgReviewRepository;
use App\Repositories\Oag\Crime\CaseReviewRepository;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use DataTables;

/**
 * Criminal Prosecution Division procedure, steps 5-12: the assigned lawyer
 * submits the file (brief + charge + recommendation) to the DPP; the DPP
 * returns it for revision or forwards it to the AG; the AG approves it
 * (signing the charge when it is a prosecution) or returns it to the DPP,
 * who sends it back to the lawyer. Each submission row is one round.
 */
class AgReviewController extends Controller
{
    use AuthorizesCriminalCase;

    protected $agReviewRepository;
    protected $caseReviewRepository;
    protected $criminalCaseRepository;

    public function __construct(
        AgReviewRepository $agReviewRepository,
        CaseReviewRepository $caseReviewRepository,
        CriminalCaseRepository $criminalCaseRepository
    ) {
        $this->agReviewRepository = $agReviewRepository;
        $this->caseReviewRepository = $caseReviewRepository;
        $this->criminalCaseRepository = $criminalCaseRepository;
    }

    public function index()
    {
        $user = auth()->user();
        abort_unless($this->mayViewSubmissions($user), 403);

        $rows = $this->visibleSubmissions();
        $stageCounts = $rows->countBy('stage');

        // What is waiting on this user, oldest first, as cards above the list.
        if ($user->can('DecideAgReview:Case')) {
            $queue = $rows->where('stage', AgReview::STATUS_PENDING_AG);
            $queueTitle = 'Waiting for your decision';
            $queueSince = 'forwarded_to_ag_at';
        } elseif ($user->can('Review:Case')) {
            $queue = $rows->whereIn('stage', [AgReview::STATUS_PENDING_DPP, AgReview::STATUS_RETURNED_BY_AG]);
            $queueTitle = 'Waiting for your review';
            $queueSince = 'submitted_at';
        } elseif ($user->hasRole('user')) {
            // A returned round is finished; the case waits for a new round
            // unless one has already been submitted.
            $active = $rows->whereIn('stage', AgReview::ACTIVE_STATUSES)->pluck('case_id')->all();
            $queue = $rows->where('stage', AgReview::STATUS_RETURNED)->whereNotIn('case_id', $active)->unique('case_id');
            $queueTitle = 'Returned to you for revision';
            $queueSince = 'dpp_decided_at';
        } else {
            $queue = collect();
            $queueTitle = null;
            $queueSince = null;
        }
        $queue = $queue->sortBy(fn ($r) => $r->{$queueSince} ?? $r->submitted_at)->values();

        // Procedure 16: lost cases also wait for the AG, to decide on an appeal.
        $lostCases = $user->can('DecideAppealGrounds:Case')
            ? $this->criminalCaseRepository->getForDataTable()->where('awaiting_ag_appeal', true)->unique('id')->sortBy('appeal_deadline')->values()
            : collect();

        // Procedure 15(3): so do appeals by the accused, for the AG or the DPP to allocate.
        $accusedAppeals = \App\Models\OAG\Crime\AppealNotice::with('case')->whereHas('case')
            ->whereIn('status', ['with_ag', 'with_dpp'])->oldest('received_date')->get()
            ->filter(fn ($notice) => $notice->canAllocate($user))->values();
        $waiting = $queue->count() + $lostCases->count() + $accusedAppeals->count();

        return view('oag.crime.ag_reviews.index', compact('waiting', 'accusedAppeals', 'lostCases', 'queue', 'queueTitle', 'queueSince', 'stageCounts'));
    }

    /** The criminal-division roles, or anyone given its permissions directly (e.g. a deputy allocator). */
    private function mayViewSubmissions($user): bool
    {
        return $user->hasAnyRole(['dpp', 'ag', 'registrar', 'user', 'super_admin'])
            || $user->canAny(['Allocate:Case', 'Reallocate:Case', 'Review:Case', 'DecideAgReview:Case', 'Create:Case', 'FileCourtCase:Case']);
    }

    /**
     * Submissions the signed-in user may see: all of them for the DPP, AG,
     * Registry and admin; for a lawyer only those on their own cases.
     */
    private function visibleSubmissions(string $search = '')
    {
        $user = auth()->user();
        $rows = $this->agReviewRepository->getForDataTable($search);
        if (\App\Support\CrimeAccess::ownOnly($user)) {
            $rows = $rows->filter(fn ($r) => (int) $r->lawyer_id === (int) $user->id || (int) $r->submitted_by === (int) $user->id)->values();
        }

        return $rows;
    }

    public function getDataTables(Request $request)
    {
        abort_unless($this->mayViewSubmissions(auth()->user()), 403);

        $rows = $this->visibleSubmissions((string) $request->input('search.value', ''));
        if (array_key_exists((string) $request->input('stage'), AgReview::STATUSES)) {
            $rows = $rows->where('stage', $request->input('stage'))->values();
        }

        // Where each case is today, long after its charge was approved.
        $now = $this->criminalCaseRepository->getForDataTable()->pluck('status_label', 'id');
        $rows->each(fn ($row) => $row->case_now = $now[$row->case_id] ?? null);

        return DataTables::of($rows)->make(true);
    }

    /**
     * Lawyer: submit the reviewed file to the DPP. Needs a case review (any
     * finding — insufficient evidence also goes up for approval now) and no
     * submission already in play.
     */
    public function create($id)
    {
        abort_unless(auth()->user()->hasRole('user'), 403);

        $case = $this->criminalCaseRepository->getById($id);
        abort_if(!$case, 404);
        $this->assertCanActOnCase($case, auth()->user());
        $this->assertCaseIsActionable($case);
        $caseReview = $this->assertReadyForSubmission($case);

        // The recommendation is decided in the Case Review; older reviews
        // without one must be completed there first.
        if (!$this->reviewRecommendation($caseReview)) {
            return redirect()->route('crime.CaseReview.edit', $caseReview->id)
                ->with('error', 'Check the finding, recommendation and reason in the Case Review, and save it, before submitting the file to the DPP.');
        }

        $previous = $this->agReviewRepository->getLatestForCase($case->id);
        // On a resubmission the previous round's charge and brief documents
        // come forward (ticked); the lawyer unticks ones that no longer apply.
        $carryForward = $previous
            ? $previous->documents()->whereIn('type', ['charge', 'brief'])->get()
            : collect();

        return view('oag.crime.ag_reviews.create', compact('case', 'caseReview', 'previous', 'carryForward'));
    }

    public function store(\App\Http\Requests\Oag\Crime\AgReviewStoreRequest $request)
    {
        $case = $this->criminalCaseRepository->getById($request->input('case_id'));
        abort_if(!$case, 404);

        $data = $request->safe()->only(['case_id', 'submitted_at', 'submission_notes']);
        // Taken from the lawyer's Case Review (validated there to fit the finding).
        $caseReview = $this->caseReviewRepository->getReviewsByCaseId($case->id)->first();
        $data['recommendation'] = $this->reviewRecommendation($caseReview);
        abort_unless($data['recommendation'], 403, 'Check the finding, recommendation and reason in the Case Review, and save it, before submitting the file to the DPP.');
        $data['status'] = AgReview::STATUS_PENDING_DPP;
        $data['ag_decision'] = 'pending';
        $data['submitted_by'] = auth()->id();
        $data['created_by'] = auth()->id();
        $data['updated_by'] = null;

        // Resolve the kept documents before the new round exists (it would
        // otherwise count as "the latest round" and have none).
        $kept = $request->keptDocuments();
        $agReview = $this->agReviewRepository->create($data);

        // Documents kept from the previous round: copied, so each round keeps
        // its own record even if the lawyer later replaces them.
        foreach ($kept as $old) {
            if (Storage::disk('local')->exists($old->path)) {
                $newPath = "ag-reviews/{$agReview->id}/" . basename($old->path);
                Storage::disk('local')->copy($old->path, $newPath);
                $agReview->documents()->create([
                    'type' => $old->type, 'path' => $newPath, 'original_name' => $old->original_name,
                    'size' => $old->size, 'uploaded_by' => $old->uploaded_by,
                ]);
            }
        }
        foreach ($request->file('charge_files', []) as $file) {
            $this->addDocument($agReview, 'charge', $file);
        }
        foreach ($request->file('brief_files', []) as $file) {
            $this->addDocument($agReview, 'brief', $file);
        }

        $this->notifyDpp($agReview);

        return redirect()->route('crime.criminalCase.index')
            ->with('success', 'File submitted to the DPP for review.');
    }

    /**
     * Tells the DPP (whoever holds Review:Case through the dpp role) that a
     * file is waiting in their queue. A failed mail never blocks the submission.
     */
    private function notifyDpp(AgReview $agReview): void
    {
        foreach (\App\Models\User::role('dpp')->get() as $dpp) {
            try {
                $dpp->notify(new \App\Notifications\BriefSubmittedForDppReview($agReview));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('DPP submission notification failed', [
                    'recipient_id' => $dpp->id,
                    'ag_review_id' => $agReview->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function show($id)
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);
        // As in the list: a lawyer also keeps sight of a submission they made.
        $user = auth()->user();
        if (! ($user->hasRole('user') && (int) $agReview->submitted_by === (int) $user->id)) {
            $this->assertCanViewCaseRecord($agReview->case);
        }

        $agReview->load(['case.lawyer', 'case.accused', 'case.victims', 'case.offences', 'case.island', 'submittedBy', 'dpp']);
        $caseReview = $this->caseReviewRepository->getReviewsByCaseId($agReview->case_id)->first();
        $priorSubmissions = $this->agReviewRepository->getPriorSubmissions($agReview->case_id, $agReview->id);

        return view('oag.crime.ag_reviews.show', compact('agReview', 'caseReview', 'priorSubmissions'));
    }

    /**
     * DPP (Review:Case):
     * - a new submission: forward it to the AG, or return it to the lawyer;
     * - a file the AG returned: send it back to the lawyer with the AG's
     *   comments (procedure step 9).
     */
    public function dppDecision(Request $request, $id)
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);
        abort_unless($agReview->canDppAct(auth()->user()), 403, 'This submission is not waiting for the DPP.');

        $fromAg = $agReview->stage() === AgReview::STATUS_RETURNED_BY_AG;
        $validated = $request->validate([
            'action' => $fromAg ? 'required|in:return' : 'required|in:forward,return',
            'dpp_comments' => ($fromAg ? 'nullable' : 'required_if:action,return') . '|nullable|string|max:5000',
        ], [
            'dpp_comments.required_if' => 'Tell the lawyer what to work on when returning the file.',
        ]);

        $data = [
            'dpp_id' => auth()->id(),
            'dpp_decided_at' => now(),
            'updated_by' => auth()->id(),
        ];

        if ($fromAg) {
            // Keep the DPP's earlier forwarding note alongside the new one.
            $data['dpp_comments'] = trim(($agReview->dpp_comments ? $agReview->dpp_comments . "\n\n" : '')
                . ($validated['dpp_comments'] ?? ''));
            $data['status'] = AgReview::STATUS_RETURNED;
            $message = 'File returned to the lawyer with the AG\'s comments.';
        } elseif ($validated['action'] === 'forward') {
            $data['dpp_comments'] = $validated['dpp_comments'] ?? null;
            $data['status'] = AgReview::STATUS_PENDING_AG;
            $data['forwarded_to_ag_at'] = now('Pacific/Tarawa')->toDateString();
            $message = 'File forwarded to the AG.';
        } else {
            $data['dpp_comments'] = $validated['dpp_comments'];
            $data['status'] = AgReview::STATUS_RETURNED;
            $message = 'File returned to the lawyer for revision.';
        }

        $this->agReviewRepository->update($agReview->id, $data);

        return redirect()->route('crime.ag-reviews.index')->with('success', $message);
    }

    /** AG: record the decision on a file the DPP forwarded. */
    public function edit($id)
    {
        abort_unless(auth()->user()->can('DecideAgReview:Case'), 403);

        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);
        abort_unless($agReview->isPending(), 403, 'This file is not waiting for the AG\'s decision.');

        $agReview->load(['case.accused', 'case.victims', 'case.offences', 'case.island', 'case.lawyer', 'dpp']);

        $caseReview = $this->caseReviewRepository->getReviewsByCaseId($agReview->case_id)->first();

        // If this is a resubmission after a return, show that history so
        // the AG can check whether their earlier concerns were addressed.
        $priorSubmissions = $this->agReviewRepository->getPriorSubmissions($agReview->case_id, $agReview->id);

        return view('oag.crime.ag_reviews.edit', compact('agReview', 'caseReview', 'priorSubmissions'));
    }

    public function update(\App\Http\Requests\Oag\Crime\AgReviewUpdateRequest $request, $id)
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);

        $validated = $request->validated();
        $approved = $validated['ag_decision'] === 'approved';

        $data = [
            'ag_decision' => $validated['ag_decision'],
            'decision_date' => $validated['decision_date'],
            'ag_comments' => $validated['ag_comments'] ?? null,
            // Approved -> on to the Registry. Returned -> to the DPP, who
            // sends it back to the lawyer (procedure step 9).
            'status' => $approved ? AgReview::STATUS_APPROVED : AgReview::STATUS_RETURNED_BY_AG,
            'charge_signed_at' => $approved && $agReview->isProsecution() ? $validated['decision_date'] : null,
            'updated_by' => auth()->id(),
        ];

        if ($approved && $agReview->isProsecution()) {
            $data += $this->storeSignature($request, $agReview);
        }

        $this->agReviewRepository->update($id, $data);

        if ($approved && $agReview->isProsecution()) {
            if ($request->file('signed_charge_file')) {
                $this->addDocument($agReview, 'signed_charge', $request->file('signed_charge_file'));
            }
        }

        return redirect()->route('crime.ag-reviews.index')
            ->with('success', $approved ? 'AG decision recorded.' : 'File returned to the DPP with your comments.');
    }

    /**
     * Keep the AG's signature with this decision (its own copy, so a later
     * change to the saved signature never alters a signed charge), and
     * remember it for next time when asked.
     */
    private function storeSignature(\App\Http\Requests\Oag\Crime\AgReviewUpdateRequest $request, AgReview $agReview): array
    {
        $user = $request->user();
        $disk = Storage::disk('local');
        $useSaved = $request->boolean('use_saved_signature') && $request->savedSignaturePath();
        $png = $useSaved ? $disk->get($request->savedSignaturePath()) : $request->signaturePng();

        $path = 'signatures/ag-reviews/'.$agReview->id.'-'.now()->format('YmdHis').'.png';
        $disk->put($path, $png);

        if (!$useSaved && $request->boolean('remember_signature')) {
            $saved = 'signatures/users/'.$user->id.'.png';
            $disk->put($saved, $png);
            $user->forceFill(['signature_path' => $saved])->save();
        }

        return [
            'ag_signature_path' => $path,
            'ag_signed_by' => $user->id,
            'ag_signed_at' => now(),
        ];
    }

    public function destroy($id)
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);
        abort_unless(
            $agReview->canBeDeletedBy(auth()->user()),
            403,
            in_array($agReview->stage(), [AgReview::STATUS_PENDING_DPP, AgReview::STATUS_PENDING_AG], true)
                ? 'Only the DPP can withdraw a submission.'
                : 'A decided submission is a permanent record and cannot be deleted.'
        );

        $this->agReviewRepository->deleteById($id);

        return redirect()->route('crime.ag-reviews.index')
            ->with('success', 'Submission withdrawn.');
    }

    /**
     * Draft charges, brief/supporting documents and the signed charge: for
     * the case's lawyer, the DPP, the AG and the Registry (which files the
     * signed charge in court).
     */
    public function download($id, $document)
    {
        $doc = $this->viewableDocument($id, $document);

        return Storage::disk('local')->download($doc->path, $doc->original_name);
    }

    /**
     * The document shown inside the page (PDF/image viewer, or the raw .docx
     * for the in-browser Word preview), not as a download.
     */
    public function preview($id, $document)
    {
        $doc = $this->viewableDocument($id, $document);
        abort_if($doc->previewKind() === 'none', 404, 'This file type cannot be previewed. Download it instead.');

        return response()->file(Storage::disk('local')->path($doc->path), [
            'Content-Type' => $doc->mimeType(),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ])->setContentDisposition(
            'inline',
            str_replace(['/', '\\'], '_', $doc->original_name),
            preg_replace('/[^A-Za-z0-9._ -]/', '_', \Illuminate\Support\Str::ascii($doc->original_name)) ?: 'document'
        );
    }

    /** Comments on one document, for the preview panel. */
    public function comments($id, $document)
    {
        $doc = $this->viewableDocument($id, $document, requireFile: false);
        $user = auth()->user();

        return response()->json([
            'comments' => $doc->comments()->with('user.roles')->get()->map->toPanelArray($user),
        ]);
    }

    public function storeComment(Request $request, $id, $document)
    {
        $doc = $this->viewableDocument($id, $document, requireFile: false);
        $validated = $request->validate(['body' => 'required|string|max:5000']);

        $comment = $doc->comments()->create([
            'user_id' => auth()->id(),
            'body' => trim($validated['body']),
        ])->load('user.roles');

        if ($request->expectsJson()) {
            return response()->json(['comment' => $comment->toPanelArray(auth()->user())], 201);
        }

        return back()->with('success', 'Comment added.');
    }

    /** A commenter can remove their own comment. */
    public function destroyComment(Request $request, $id, $document, $comment)
    {
        $doc = $this->viewableDocument($id, $document, requireFile: false);
        $row = $doc->comments()->whereKey($comment)->firstOrFail();
        abort_unless($row->user_id === auth()->id(), 403, 'You can only delete your own comments.');
        $row->delete();

        return $request->expectsJson() ? response()->noContent() : back()->with('success', 'Comment deleted.');
    }

    /**
     * A document of this submission that the signed-in user may see: the DPP,
     * AG, Registry and admin see all; a lawyer only on cases they act on.
     */
    private function viewableDocument($id, $document, bool $requireFile = true): AgReviewDocument
    {
        $agReview = $this->agReviewRepository->getById($id);
        abort_if(!$agReview, 404);
        $doc = $agReview->documents()->whereKey($document)->first();
        abort_if(!$doc, 404);

        $user = auth()->user();
        abort_unless($user->hasAnyRole(['dpp', 'ag', 'registrar', 'user', 'super_admin']), 403);
        if (!$user->hasAnyRole(['dpp', 'ag', 'registrar', 'super_admin'])) {
            $this->assertCanActOnCase($agReview->case, $user);
        }

        abort_if($requireFile && !Storage::disk('local')->exists($doc->path), 404);

        return $doc;
    }

    /**
     * A case can be submitted once it has a case review, as long as nothing
     * is already with the DPP/AG or approved. Returns that review.
     */
    private function assertReadyForSubmission($case)
    {
        $review = $this->caseReviewRepository->getReviewsByCaseId($case->id)->first();
        abort_unless(
            $review && array_key_exists($review->evidence_status, AgReview::RECOMMENDATIONS_BY_EVIDENCE),
            403,
            'Complete the Case Review (evidence finding) before submitting the file to the DPP.'
        );

        abort_if(
            $this->agReviewRepository->hasActiveSubmission($case->id),
            403,
            'This file is already with the DPP or the AG, or has been approved.'
        );

        return $review;
    }

    /** The review's recommendation, if it and the reason still fit the finding. */
    private function reviewRecommendation($caseReview): ?string
    {
        return \App\Support\DppSubmission::problemWith($caseReview) ? null : $caseReview->recommendation;
    }

    private function addDocument(AgReview $agReview, string $type, UploadedFile $file): void
    {
        $agReview->documents()->create([
            'type' => $type,
            'path' => $file->store("ag-reviews/{$agReview->id}", 'local'),
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'uploaded_by' => auth()->id(),
        ]);
    }
}

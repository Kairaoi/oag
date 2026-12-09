<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\AppealNotice;
use App\Models\OAG\Crime\CaseReallocation;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Notifications\AppealNeedsAction;
use App\Rules\UserHasRole;
use App\Support\CaseResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Procedure step 15(3): when the accused appeals, the law clerk brings the
 * appeal to the AG, who sends it to the DPP for allocation or allocates it
 * directly. The allocated lawyer then records and handles the appeal.
 */
class AppealNoticeController extends Controller
{
    use AuthorizesCriminalCase;

    public function index()
    {
        $user = auth()->user();
        $rows = $this->visibleCaseRecords(AppealNotice::with(['case.lawyer', 'defenceAppeals', 'defenceCourtOfAppeals']))
            ->orderByDesc('received_date')->orderByDesc('id')->get()
            ->map(function (AppealNotice $notice) use ($user) {
                $appeal = $notice->recordedAppeal();
                $toRecord = $notice->status === AppealNotice::STATUS_ALLOCATED && ! $appeal && ! $notice->retrial_id;
                // Who acts next, what they do, and since when it has been theirs.
                [$who, $what, $since] = match (true) {
                    $notice->status === AppealNotice::STATUS_WITH_AG => ['AG', 'Allocate it, or send it to the DPP', $notice->received_date],
                    $notice->status === AppealNotice::STATUS_WITH_DPP => ['DPP', 'Allocate it to a lawyer', $notice->ag_actioned_at?->copy()->setTimezone('Pacific/Tarawa')],
                    $toRecord => ['Lawyer', 'Record the appeal', $notice->allocated_at?->copy()->setTimezone('Pacific/Tarawa')],
                    $notice->retrial_id !== null => [null, 'New trial ordered', null],
                    $this->isDecided($appeal) => [null, 'Appeal decided', null],
                    default => ['Lawyer', 'Handle the appeal in court', null],
                };

                return (object) [
                    'notice' => $notice,
                    'who' => $who,
                    'what' => $what,
                    'days' => $since ? $this->daysSince($since) : null,
                    'todo' => match (true) {
                        $notice->canAllocate($user) => 'Allocate',
                        $toRecord && $user->hasRole('user') && (int) $notice->case->lawyer_id === (int) $user->id => 'Open',
                        default => null,
                    },
                ];
            })->sortByDesc(fn ($row) => $row->todo !== null)->values();

        return view('oag.crime.appeal_notices.index', compact('rows'));
    }

    public function create($caseId)
    {
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $case = CriminalCase::find($caseId);
        abort_if(!$case, 404);
        if ($reason = $this->whyCannotRegister($case)) {
            return $this->backToCase($case, $reason);
        }
        $courtCases = $this->appealableJudgments($case);

        return view('oag.crime.appeal_notices.create', compact('case', 'courtCases'));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $case = CriminalCase::find($request->input('case_id'));
        abort_if(!$case, 404);
        if ($reason = $this->whyCannotRegister($case)) {
            return $this->backToCase($case, $reason);
        }
        $courtCases = $this->appealableJudgments($case);

        $validated = $request->validate([
            'case_id' => 'required|exists:cases,id',
            'court_case_id' => 'required|in:' . $courtCases->pluck('id')->implode(','),
            'received_date' => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            'notes' => 'nullable|string|max:5000',
        ]);

        $notice = AppealNotice::create($validated + [
            'status' => AppealNotice::STATUS_WITH_AG,
            'registered_by' => auth()->id(),
        ]);

        $this->notifyAg($notice);

        return redirect()->route('crime.appeal-notices.show', $notice->id)
            ->with('success', 'Appeal by the accused recorded and brought to the AG.');
    }

    /** Procedure 15(3): "the law clerk will bring up the appeal to the AG". */
    private function notifyAg(AppealNotice $notice): void
    {
        foreach (User::role('ag')->get() as $ag) {
            try {
                $ag->notify(new \App\Notifications\CourtCaseAppealed($notice));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Appeal-lodged notification failed', [
                    'recipient_id' => $ag->id,
                    'appeal_notice_id' => $notice->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function show($id)
    {
        // Cancelled ones too: the AG's earlier notification still links here.
        $notice = AppealNotice::withTrashed()->with(['case.lawyer', 'case.accused', 'case.island', 'courtCase', 'registeredBy', 'ag', 'allocatedLawyer', 'allocatedBy'])->find($id);
        abort_if(!$notice, 404);
        $this->assertCanViewCaseRecord($notice->case);

        $lawyers = User::role('user')->whereNull('blocked_at')->orderBy('name')->pluck('name', 'id');

        $appeal = $notice->recordedAppeal();
        $appealDecided = $this->isDecided($appeal);

        return view('oag.crime.appeal_notices.show', compact('notice', 'lawyers', 'appeal', 'appealDecided'));
    }

    private function isDecided(AppealDetail|\App\Models\OAG\Crime\CourtOfAppeal|null $appeal): bool
    {
        return $appeal && ($appeal->judgment_delivered_date || in_array($appeal->appeal_status, CaseResult::FAILED_APPEAL, true));
    }

    /**
     * Registry: the appeal was recorded by mistake. The entry is kept (soft
     * deleted, with who cancelled it and why) but no longer counts anywhere.
     */
    public function cancel(Request $request, $id)
    {
        $notice = AppealNotice::find($id);
        abort_if(!$notice, 404);
        abort_unless(auth()->user()->can('RecordCourtNotice:Case'), 403);

        $validated = $request->validate(['cancel_reason' => 'required|string|max:500'], [
            'cancel_reason.required' => 'Write why this was recorded by mistake.',
        ]);

        // Locked and re-read, in case the AG or DPP allocates it at this moment.
        $cancelled = DB::transaction(function () use ($id, $validated) {
            $notice = AppealNotice::lockForUpdate()->find($id);
            if (! $notice?->canCancel(auth()->user())) {
                return false;
            }
            $notice->update(['notes' => ltrim($notice->notes . "\n\n" . 'Cancelled on ' . now('Pacific/Tarawa')->format('j M Y')
                . ' by ' . auth()->user()->name . ': ' . $validated['cancel_reason'])]);
            $notice->delete();

            return true;
        });
        if (! $cancelled) {
            return redirect()->route('crime.appeal-notices.show', $id)
                ->with('error', 'This appeal has already been given to a lawyer, so it can no longer be cancelled here.');
        }

        $roles = $notice->status === AppealNotice::STATUS_WITH_DPP ? ['ag', 'dpp'] : ['ag'];
        foreach (User::role($roles)->get()->merge(count($roles) > 1 ? \App\Support\CaseSteps::people('Allocate:Case') : []) as $user) {
            try {
                $user->notify(new \App\Notifications\AppealNoticeCancelled($notice, $validated['cancel_reason']));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Appeal-cancelled notification failed', [
                    'recipient_id' => $user->id,
                    'appeal_notice_id' => $notice->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect()->route('crime.appeal-notices.index')
            ->with('success', 'Cancelled. The case is back to where it was, and the ' . (count($roles) > 1 ? 'AG and DPP have' : 'AG has') . ' been told.');
    }

    /** AG: send the appeal to the DPP for allocation. */
    public function sendToDpp(Request $request, $id)
    {
        $notice = AppealNotice::find($id);
        abort_if(!$notice, 404);
        abort_unless($notice->canSendToDpp(auth()->user()), 403);

        $validated = $request->validate(['ag_comments' => 'nullable|string|max:5000']);

        $notice->update([
            'status' => AppealNotice::STATUS_WITH_DPP,
            'ag_id' => auth()->id(),
            'ag_actioned_at' => now(),
            'ag_comments' => $validated['ag_comments'] ?? null,
        ]);

        AppealNeedsAction::send(\App\Support\CaseSteps::people('Allocate:Case'), $notice->case,
            'The AG sent you an appeal by the accused to allocate to a lawyer', route('crime.appeal-notices.show', $notice->id));

        return redirect()->route('crime.appeal-notices.index')->with('success', 'Appeal sent to the DPP for allocation.');
    }

    /**
     * AG (directly) or DPP (after the AG sent it): allocate the appeal to a
     * lawyer. If that is not the case's current lawyer, the case is
     * reallocated to them so they can record and handle the appeal.
     */
    public function allocate(Request $request, $id)
    {
        $notice = AppealNotice::with('case')->find($id);
        abort_if(!$notice, 404);
        abort_unless($notice->canAllocate(auth()->user()), 403);

        $validated = $request->validate([
            'allocated_lawyer_id' => ['required', 'exists:users,id,blocked_at,NULL', new UserHasRole('user')],
            'ag_comments' => 'nullable|string|max:5000',
        ]);

        DB::transaction(function () use ($notice, $validated) {
            $byAg = $notice->status === AppealNotice::STATUS_WITH_AG;
            $case = $notice->case;
            $lawyerId = (int) $validated['allocated_lawyer_id'];

            $notice->update(array_filter([
                'status' => AppealNotice::STATUS_ALLOCATED,
                'allocated_lawyer_id' => $lawyerId,
                'allocated_by' => auth()->id(),
                'allocated_at' => now(),
                'ag_id' => $byAg ? auth()->id() : null,
                'ag_actioned_at' => $byAg ? now() : null,
                'ag_comments' => $byAg ? ($validated['ag_comments'] ?? null) : null,
            ], fn ($v) => $v !== null));

            if ((int) $case->lawyer_id !== $lawyerId) {
                CaseReallocation::create([
                    'case_id' => $case->id,
                    'from_lawyer_id' => $case->lawyer_id,
                    'to_lawyer_id' => $lawyerId,
                    'reallocation_reason' => 'Appeal by the accused allocated to this lawyer.',
                    'reallocation_date' => now('Pacific/Tarawa')->toDateString(),
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);
                $case->update(['lawyer_id' => $lawyerId, 'updated_by' => auth()->id()]);
            }
        });

        AppealNeedsAction::send(User::whereKey($validated['allocated_lawyer_id'])->get(), $notice->case,
            'An appeal by the accused has been allocated to you. Open the case and record it', route('crime.criminalCase.show', $notice->case_id));

        return redirect()->route('crime.appeal-notices.index')->with('success', 'Appeal allocated.');
    }

    /**
     * Why an appeal by the accused can't be recorded on this case, in plain
     * words for the Registry, or null when it can: the case must be active,
     * have no appeal by the accused already in hand, and have a delivered
     * judgment against the accused.
     */
    private function whyCannotRegister(CriminalCase $case): ?string
    {
        if ($case->status !== 'accepted') {
            return 'This case is not active, so no appeal can be recorded on it.';
        }
        if ($this->hasOpenAppealNotice($case->id)) {
            return 'An appeal by the accused is already being handled for this case. You can follow it under Appeals by the Accused.';
        }
        $judged = CourtCase::currentRound()->where('case_id', $case->id)->whereNotNull('judgment_delivered_date')->exists();
        if (!$judged) {
            return 'No judgment has been recorded for this case yet. An appeal by the accused can be recorded once the judgment is in.';
        }
        if ($this->appealableJudgments($case)->isEmpty()) {
            return 'There is nothing for the accused to appeal: the court found in their favour (not guilty, dismissed or withdrawn). '
                . 'If the OAG wants to appeal, the AG advises it from the court case and the DPP passes it to the lawyer.';
        }

        return null;
    }

    /** Delivered judgments against the accused (not an acquittal, dismissal or withdrawal). */
    private function appealableJudgments(CriminalCase $case)
    {
        return CourtCase::currentRound()->where('case_id', $case->id)
            ->whereNotNull('judgment_delivered_date')
            ->orderByDesc('judgment_delivered_date')
            ->get()
            ->reject(fn ($cc) => in_array($cc->verdict, CourtCase::NOT_AGAINST_ACCUSED, true))
            ->values();
    }

    /** Back to the case (or the case list if it can't be opened) with the reason shown. */
    private function backToCase(CriminalCase $case, string $reason)
    {
        $to = $case->status === 'rejected'
            ? route('crime.criminalCase.index')
            : route('crime.criminalCase.show', $case->id);

        return redirect($to)->with('warning', $reason);
    }
}

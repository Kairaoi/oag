<?php

namespace App\Http\Controllers\Concerns;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\RegistryDispatch;
use App\Models\User;

trait AuthorizesCriminalCase
{
    /**
     * A plain lawyer may only act on cases that are unassigned or already
     * assigned to them, mirroring the datatable visibility filter in
     * CriminalCaseRepository::getForDataTable(). The DPP and super_admin
     * bypass this.
     */
    private function assertCanActOnCase(CriminalCase $case, User $user): void
    {
        if ($user->hasAnyRole(['dpp', 'super_admin'])) {
            return;
        }

        if ($case->lawyer_id !== null && (int) $case->lawyer_id !== (int) $user->id) {
            abort(403, 'You are not authorized to act on this case.');
        }
    }

    /**
     * Limits records that belong to a case (through their "case" relation) to
     * what the signed-in user may see: the Criminal Division sees all of them,
     * a lawyer only those on their own cases, and nobody else any.
     */
    private function visibleCaseRecords(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        $user = auth()->user();
        if (\App\Support\CrimeAccess::seesAll($user)) {
            return $query->whereHas('case');
        }
        abort_unless($user->hasRole('user'), 403);

        return $query->whereHas('case', fn ($case) => $case->where('lawyer_id', $user->id));
    }

    /** The same rule for opening one record. */
    private function assertCanViewCaseRecord(?CriminalCase $case): void
    {
        $user = auth()->user();
        abort_unless(
            \App\Support\CrimeAccess::seesAll($user) || ($user->hasRole('user') && $case && (int) $case->lawyer_id === (int) $user->id),
            403
        );
    }

    /** Whole days from a date to today in Tarawa. */
    private function daysSince(\Carbon\CarbonInterface $date): int
    {
        return max(0, (int) \Carbon\Carbon::parse($date->toDateString())
            ->diffInDays(\Carbon\Carbon::parse(now('Pacific/Tarawa')->toDateString()), false));
    }

    /**
     * Accused and victims are part of a case's registration details, so
     * adding, changing or removing them follows CriminalCase::canBeEditedBy().
     */
    private function assertCanEditPeopleOn(CriminalCase $case): void
    {
        abort_unless(
            $case->canBeEditedBy(auth()->user()),
            403,
            'Only the Registrar (until a lawyer accepts the case) or the DPP can add or change accused and victims.'
        );
        $this->assertCaseIsActionable($case);
    }

    /** Ids of the cases whose accused and victims the user may change, as keys. */
    private function editablePeopleCaseIds(): array
    {
        $user = auth()->user();

        return CriminalCase::get(['id', 'status', 'lawyer_id'])
            ->filter(fn (CriminalCase $case) => $case->status !== 'rejected' && $case->canBeEditedBy($user))
            ->pluck('id')->flip()->all();
    }

    /** For the general "add" pages, where no case is chosen yet. */
    private function assertMayAddPeople(): void
    {
        $user = auth()->user();
        abort_unless($user->hasAnyRole(['dpp', 'super_admin']) || $user->can('Create:Case'), 403,
            'Only the Registrar or the DPP can add accused and victims.');
    }

    /**
     * A rejected case is a dead end for every forward-moving action (allocate,
     * case review, court case, appeal, court of appeal) — the only way out of
     * "rejected" is CriminalCaseController::reallocateCase(), which does NOT
     * call this check. Every other status (including "accepted") is allowed.
     */
    private function assertCaseIsActionable(CriminalCase $case): void
    {
        if ($case->status === 'rejected') {
            abort(403, 'This case has been rejected and cannot proceed until it is reallocated.');
        }
    }

    /**
     * Related Records (Reviewed Cases / Court Cases / Appeal Cases / Court of
     * Appeal Cases) is view-only case history, gated to the lawyer/DPP/super_admin
     * roles — a registrar (registration-only) account has neither.
     */
    private function assertCanViewRelatedRecords(): void
    {
        abort_unless(auth()->user()->hasAnyRole(['user', 'dpp', 'super_admin']) || auth()->user()->can('Review:Case'), 403);
    }

    /**
     * No case may advance to court filing without a recorded AG approval
     * followed by a Registry dispatch — this is what actually enforces that
     * rule (AgReviewController/RegistryDispatchController only gate their
     * own creation, not Court Case's).
     */
    private function assertCaseIsDispatched(CriminalCase $case): void
    {
        abort_unless(
            RegistryDispatch::where('case_id', $case->id)->exists(),
            403,
            'This case must be dispatched by the Registry (following AG approval) before it can be filed in court.'
        );
    }

    /**
     * Appeal and Court of Appeal filings are gated the same way as Court
     * Case: nothing moves forward without the AG's approval on record. The
     * Workflow dropdown only offers "Appeal"/"Court of Appeal" once
     * latest_ag_decision is 'approved' — this is the server-side half of
     * that same rule, since the UI gate alone doesn't stop a direct request.
     */
    private function assertAgHasApprovedCase(CriminalCase $case): void
    {
        $latestDecision = AgReview::where('case_id', $case->id)
            ->orderByDesc('id')
            ->value('ag_decision');

        abort_unless(
            $latestDecision === 'approved',
            403,
            'This case must be approved by the Attorney General before an appeal can be filed.'
        );
    }

    /**
     * An appeal brought by the Republic (OAG as appellant) may only be filed
     * once the AG has confirmed, through a grounds-for-appeal assessment,
     * that there are grounds. Defence appeals (OAG responding) are not gated.
     */
    private function hasAgConfirmedGroundsForAppeal(int $caseId): bool
    {
        return \App\Models\OAG\Crime\AppealAssessment::currentRound()->where('case_id', $caseId)
            ->where('status', \App\Models\OAG\Crime\AppealAssessment::STATUS_CONFIRMED)
            ->where('has_grounds', true)
            ->exists();
    }

    /**
     * An appeal (or Court of Appeal filing) is against a judgment, so one
     * must have been delivered first: on a court case, or for a Court of
     * Appeal filing, on an earlier appeal.
     */
    private function assertJudgmentDeliveredForAppeal(CriminalCase $case, bool $allowAppealJudgment = false): void
    {
        $judged = \App\Models\OAG\Crime\CourtCase::currentRound()->where('case_id', $case->id)
            ->whereNotNull('judgment_delivered_date')
            ->exists();

        if (! $judged && $allowAppealJudgment) {
            $judged = \App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $case->id)
                ->whereNotNull('judgment_delivered_date')
                ->exists();
        }

        abort_unless(
            $judged,
            403,
            'An appeal can only be filed once a judgment has been delivered. Record the judgment delivered date on the court case first.'
        );
    }

    /**
     * Procedure 15(3)/16: taking a first-instance judgment further needs
     * either AG-confirmed grounds (the Republic appeals) or an allocated
     * appeal by the accused. Escalating an appeal that has already been
     * judged is not restricted here.
     */
    private function assertCourtOfAppealCleared(CriminalCase $case): void
    {
        $appealJudged = \App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $case->id)
            ->whereNotNull('judgment_delivered_date')->exists();

        abort_unless(
            $appealJudged || $this->hasAgConfirmedGroundsForAppeal($case->id) || $this->hasAllocatedAppealNotice($case->id),
            403,
            'A Court of Appeal matter needs AG-confirmed grounds for appeal, or an appeal by the accused allocated by the AG or DPP.'
        );
    }

    /**
     * Reasons a case cannot be closed yet (empty = it can be). A matter is
     * finished only once judgment is in and nothing is still running: no
     * court case awaiting judgment, no pending appeal or Court of Appeal,
     * and no grounds-for-appeal assessment mid-review.
     */
    private function caseClosureBlockers(CriminalCase $case): array
    {
        $blockers = [];

        if ($case->status !== 'accepted') {
            return ['Only an active (accepted) case can be closed.'];
        }

        $courtCases = \App\Models\OAG\Crime\CourtCase::currentRound()->where('case_id', $case->id);

        if (! (clone $courtCases)->whereNotNull('judgment_delivered_date')->exists()) {
            $blockers[] = 'No judgment has been delivered on a court case yet.';
        }
        if ((clone $courtCases)->whereNull('judgment_delivered_date')->exists()) {
            $blockers[] = 'A court case is still awaiting judgment.';
        }
        if (\App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $case->id)
            ->where('appeal_status', 'pending')->whereNull('judgment_delivered_date')->exists()) {
            $blockers[] = 'An appeal is still pending.';
        }
        if (\App\Models\OAG\Crime\CourtOfAppeal::currentRound()->where('case_id', $case->id)
            ->whereNull('judgment_delivered_date')->exists()) {
            $blockers[] = 'A Court of Appeal matter is still awaiting judgment.';
        }
        if (\App\Models\OAG\Crime\AppealAssessment::currentRound()->where('case_id', $case->id)
            ->whereIn('status', \App\Models\OAG\Crime\AppealAssessment::OPEN_STATUSES)->exists()) {
            $blockers[] = 'An appeal advised by the AG is still with the DPP.';
        }
        if ($this->hasOpenAppealNotice($case->id)) {
            $blockers[] = 'An appeal by the accused has been lodged and is not yet being handled.';
        }

        return $blockers;
    }

    /**
     * Procedure 15(3): an appeal lodged by the accused is "open" until it has
     * been allocated and the lawyer has recorded it, in the High Court or the
     * Court of Appeal.
     */
    private function hasOpenAppealNotice(int $caseId): bool
    {
        return \App\Models\OAG\Crime\AppealNotice::currentRound()->where('case_id', $caseId)
            ->where(function ($q) use ($caseId) {
                $q->whereIn('status', [\App\Models\OAG\Crime\AppealNotice::STATUS_WITH_AG, \App\Models\OAG\Crime\AppealNotice::STATUS_WITH_DPP])
                    ->orWhere(fn ($q) => $q->where('status', \App\Models\OAG\Crime\AppealNotice::STATUS_ALLOCATED)
                        ->whereNotExists(fn ($d) => $d->from('appeal_details')
                            ->where('appeal_details.case_id', $caseId)
                            ->whereNull('appeal_details.deleted_at')
                            ->whereNull('appeal_details.retrial_id')
                            ->where('appeal_details.filing_date_source', 'defendant'))
                        ->whereNotExists(fn ($c) => $c->from('court_of_appeals')
                            ->where('court_of_appeals.case_id', $caseId)
                            ->whereNull('court_of_appeals.deleted_at')
                            ->whereNull('court_of_appeals.retrial_id')
                            ->where('court_of_appeals.filing_date_source', 'defendant')));
            })
            ->exists();
    }

    /** An allocated appeal by the accused, needed before a defence appeal is recorded. */
    private function hasAllocatedAppealNotice(int $caseId): bool
    {
        return \App\Models\OAG\Crime\AppealNotice::currentRound()->where('case_id', $caseId)
            ->where('status', \App\Models\OAG\Crime\AppealNotice::STATUS_ALLOCATED)
            ->exists();
    }

    /**
     * Procedure 15(1): the case was won (guilty verdict on the latest
     * judgment) and nothing is still running, so the Registry may return the
     * file to the Police. Returns that court case, or null.
     */
    private function wonCourtCaseReadyForReturn(CriminalCase $case): ?\App\Models\OAG\Crime\CourtCase
    {
        if ($this->caseClosureBlockers($case)) {
            return null;
        }

        $latest = \App\Models\OAG\Crime\CourtCase::currentRound()->where('case_id', $case->id)
            ->whereNotNull('judgment_delivered_date')
            ->orderByDesc('judgment_delivered_date')->orderByDesc('id')
            ->first();

        if (! $latest || $latest->verdict !== 'guilty') {
            return null;
        }

        // The accused may have won on appeal since.
        $appeal = \App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $case->id)->latest('id')->first();
        $higher = \App\Models\OAG\Crime\CourtOfAppeal::currentRound()->where('case_id', $case->id)->whereNotNull('judgment_delivered_date')
            ->orderByDesc('judgment_delivered_date')->orderByDesc('id')->first();
        $result = \App\Support\CaseResult::final((object) [
            'latest_verdict' => $latest->verdict,
            'judged_court_of_appeal_count' => $higher ? 1 : 0,
            'latest_court_of_appeal_outcome' => $higher?->court_outcome,
            'appeal_count' => $appeal ? 1 : 0,
            'latest_appeal_status' => $appeal?->appeal_status,
            'latest_appeal_judged' => (bool) $appeal?->judgment_delivered_date,
            'latest_appeal_outcome' => $appeal?->court_outcome,
        ]);

        return $result === 'win' ? $latest : null;
    }

    /** The latest judgment when nobody has appealed it, to show its last day to appeal. */
    private function judgmentStillAppealable(CriminalCase $case): ?\App\Models\OAG\Crime\CourtCase
    {
        $appealed = \App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $case->id)->exists()
            || \App\Models\OAG\Crime\CourtOfAppeal::currentRound()->where('case_id', $case->id)->exists();

        return $appealed ? null : \App\Models\OAG\Crime\CourtCase::currentRound()->where('case_id', $case->id)
            ->whereNotNull('judgment_delivered_date')->orderByDesc('judgment_delivered_date')->orderByDesc('id')->first();
    }

    /** 'high_court' or 'court_of_appeal': where this judgment is appealed. */
    private function appealCourtFor(\App\Models\OAG\Crime\CourtCase $judgment): string
    {
        return \App\Models\OAG\Crime\CourtCase::appealCourt($judgment->high_court_case_number, $judgment->magistrate_court_case_number,
            \App\Models\OAG\Crime\RegistryDispatch::where('case_id', $judgment->case_id)->latest('id')->value('dispatched_to'));
    }

    private function groundsNotConfirmedMessage(): string
    {
        return 'An appeal by the Republic can only be filed after the Attorney General has advised an appeal '
            . 'and the DPP has passed the file to you.';
    }
}

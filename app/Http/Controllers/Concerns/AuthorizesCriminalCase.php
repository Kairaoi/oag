<?php

namespace App\Http\Controllers\Concerns;

use App\Models\OAG\Crime\AgReview;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\CaseReview;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\OAG\Crime\RegistryDispatch;
use App\Models\User;

trait AuthorizesCriminalCase
{
    /**
     * A plain lawyer (no super_admin) may only act on cases that are
     * unassigned or already assigned to them, mirroring the datatable
     * visibility filter in CriminalCaseRepository::getForDataTable().
     * super_admin bypasses this.
     */
    private function assertCanActOnCase(CriminalCase $case, User $user): void
    {
        if ($user->hasRole('super_admin')) {
            return;
        }

        if ($case->lawyer_id !== null && (int) $case->lawyer_id !== (int) $user->id) {
            abort(403, 'You are not authorized to act on this case.');
        }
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
     * Appeal Cases) is view-only case history, gated to the lawyer/super_admin
     * roles — a registrar (registration-only) account has neither.
     */
    private function assertCanViewRelatedRecords(): void
    {
        abort_unless(auth()->user()->hasRole('user') || auth()->user()->hasRole('super_admin'), 403);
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
     * A brief & charge can't go to the AG until DPP has finalized it —
     * enforces the "DPP reviews brief & charge - finalized?" gate on the
     * "Submit to AG" action itself, not just on the DPP finalize screen.
     */
    private function assertBriefIsFinalized(CaseReview $review): void
    {
        abort_unless(
            $review->dpp_status === 'finalized',
            403,
            'This case\'s brief & charge must be finalized by the DPP before it can be submitted to the Attorney General.'
        );
    }

    /**
     * Filing/editing an appeal is restricted to whichever lawyer DPP
     * allocated it to (or super_admin/dpp overseeing it) — a lawyer can no
     * longer take up an appeal on their own initiative just because they
     * handled the original case.
     */
    private function assertAppealIsAllocated(AppealDetail $appeal, User $user): void
    {
        if ($user->hasRole('super_admin') || $user->hasRole('dpp')) {
            return;
        }

        abort_unless(
            $appeal->allocated_to !== null && (int) $appeal->allocated_to === (int) $user->id,
            403,
            'This appeal has not been allocated to you.'
        );
    }
}

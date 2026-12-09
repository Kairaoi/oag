<?php

namespace App\Support;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What is waiting on a user in the criminal workflow, by role/permission.
 * Shared by the Crime Board and the dashboard so both list the same work.
 *
 * $rows are the user's visible case rows from
 * CriminalCaseRepository::getForDataTable().
 */
class CrimeAttention
{
    /**
     * What is waiting on this user, step by step through the workflow.
     * Each item: [label, count, url, icon].
     */
    public static function for(User $user, Collection $rows): array
    {
        $items = [];
        $stageUrl = fn ($stage) => route('crime.boards.index', ['stage' => $stage]);
        $add = function (string $label, int $count, string $url, string $icon) use (&$items) {
            if ($count > 0) {
                $items[] = compact('label', 'count', 'url', 'icon');
            }
        };

        if ($user->can('Allocate:Case')) {
            $add('Cases to allocate to a lawyer', $rows->where('case_status', 'Pending Allocation')->count(), $stageUrl('allocation'), 'fa-inbox');
        }

        if ($user->can('Reallocate:Case')) {
            $add('Rejected cases — choose another lawyer', $rows->where('status', 'rejected')->count(), route('crime.criminalCase.index'), 'fa-exchange-alt');
        }

        if ($user->can('Review:Case')) {
            // Procedure 5-9: the DPP reviews submissions and passes AG returns back to the lawyer.
            $add('Submissions to review (brief and charge)', $rows->where('case_status', 'With DPP')->count(), $stageUrl('dpp'), 'fa-user-tie');
            $add('Returned by the AG — send back to the lawyer', $rows->where('case_status', 'Returned by AG')->count(), $stageUrl('dpp'), 'fa-undo');
        }

        if ($user->can('Allocate:Case')) {
            $add('Appeals by the accused to allocate', \App\Models\OAG\Crime\AppealNotice::where('status', 'with_dpp')->count(), route('crime.appeal-notices.index'), 'fa-user-check');
            foreach (AppealAssessment::with('case')->where('status', AppealAssessment::STATUS_ADVISED)->latest('id')->get() as $a) {
                $add('AG advised an appeal — pass to the lawyer: ' . ($a->case->case_name ?? 'case'), 1, route('crime.appeal-assessments.show', $a->id), 'fa-share');
            }
        }

        if ($user->can('Close:Case')) {
            $add('Finished matters ready to close', $rows->where('can_close', true)->where('awaiting_ag_appeal', false)->count(), route('crime.criminalCase.index'), 'fa-lock');
        }

        if ($user->hasRole('user')) {
            $mine = $rows->filter(fn ($r) => (int) $r->lawyer_id === (int) $user->id);
            $add('Cases allocated to you to accept or reject', $mine->whereIn('status', ['allocated', 'reallocated'])->count(), route('crime.criminalCase.index'), 'fa-user-check');
            $add('Accepted cases awaiting your case review', $mine->where('case_status', 'Under Review')->count(), $stageUrl('review'), 'fa-clipboard-list');
            $add('Reviewed files to submit to the DPP', $mine->where('case_status', 'Reviewed')->count(), $stageUrl('review'), 'fa-stamp');
            $add('Returned for revision (DPP or AG comments)', $mine->where('case_status', 'Returned for Revision')->count(), $stageUrl('review'), 'fa-undo');
            $add('Dispatched cases to file in court', $mine->where('case_status', 'Dispatched')->count(), $stageUrl('registry'), 'fa-gavel');

            $add('Court hearings — record what happened', \App\Models\OAG\Crime\CourtHearing::resultNeeded()->whereIn('case_id', $mine->pluck('id'))->count(), route('crime.court-hearings.index', ['filter' => 'needed']), 'fa-calendar-check');
            $add('Appeals by the accused allocated to you', $mine->where('case_status', 'Appeal Allocated')->count(), route('crime.criminalCase.index'), 'fa-balance-scale');
            // Procedure 16(2): the AG advised an appeal and the DPP passed the file on.
            $add('Appeals advised by the AG — lodge the appeal', $mine->filter(fn ($r) => $r->confirmed_grounds_count > 0 && $r->appeal_count == 0 && $r->court_of_appeal_count == 0)->count(), route('crime.criminalCase.index'), 'fa-balance-scale');
        }

        if ($user->hasRole('user')) {
            foreach ($mine->whereNotNull('findings_due_id')->unique('id') as $r) {
                $add("Appeal decided — record the court's findings: " . $r->case_name, 1, route('crime.appeal-assessments.outcome.edit', $r->findings_due_id), 'fa-gavel');
            }
        }

        if ($user->can('DecideAgReview:Case')) {
            $add('Cases submitted for your approval', $rows->where('case_status', 'Submitted to AG')->count(), route('crime.ag-reviews.index'), 'fa-stamp');
            // Procedure 16(1): lost cases on which the AG decides whether to appeal.
            $add('Lost cases — decide on an appeal', $rows->where('awaiting_ag_appeal', true)->unique('id')->count(), route('crime.ag-reviews.index'), 'fa-balance-scale');
            $add('Appeals by the accused to allocate or send to the DPP', \App\Models\OAG\Crime\AppealNotice::where('status', 'with_ag')->count(), route('crime.appeal-notices.index'), 'fa-file-import');
        }

        // Lost cases whose last day to appeal is close: the AG advises, the DPP passes on, the lawyer lodges.
        if ($user->hasRole('user') || $user->canAny(['Review:Case', 'DecideAgReview:Case'])) {
            $all = $user->canAny(['Review:Case', 'DecideAgReview:Case']);
            foreach ($rows->filter(fn ($r) => $r->appeal_deadline && $r->case_status === 'Judgment — Lost' && ($all || (int) $r->lawyer_id === (int) $user->id))->unique('id')->sortBy('appeal_deadline') as $r) {
                $deadline = \Carbon\Carbon::parse($r->appeal_deadline);
                $left = \App\Models\OAG\Crime\CourtCase::daysLeft($deadline);
                if ($left >= 0 && $left <= \App\Console\Commands\SendAppealDeadlineReminders::DAYS_BEFORE) {
                    $add('Last day to appeal is ' . $deadline->format('j M Y') . ': ' . $r->case_name, 1, route('crime.criminalCase.show', $r->id), 'fa-hourglass-end');
                }
            }
        }

        if ($user->can('FileCourtCase:Case')) {
            $add('AG-approved cases to dispatch to the High Court Registry', $rows->where('case_status', 'AG Approved')->count(), $stageUrl('registry'), 'fa-paper-plane');
        }

        if ($user->can('RecordClosure:Case')) {
            $add('AG-approved files to return to the Police', $rows->where('case_status', 'Approved — Return to Police')->count(), $stageUrl('registry'), 'fa-undo-alt');
            $add('Files with the Police — record when they come back', $rows->where('case_status', 'Waiting for Police')->count(), route('crime.police-returns.index'), 'fa-hourglass-half');
            // Procedure 15(1)-(2).
            $add('Won cases to return to the Police', $rows->where('can_return_after_judgment', true)->count(), route('crime.criminalCase.index'), 'fa-undo-alt');
        }

        if ($user->can('RecordCourtNotice:Case')) {
            $add('Judgments to copy for the AG and law librarian', \App\Models\OAG\Crime\CourtCase::whereNotNull('judgment_delivered_date')->whereNull('judgment_copies_distributed_at')
                ->whereHas('case', fn ($q) => $q->where('status', 'accepted'))->count(), route('crime.court-cases.index'), 'fa-copy');
        }

        return $items;
    }
}

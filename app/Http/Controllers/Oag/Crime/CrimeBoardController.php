<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\Accused;
use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\Victim;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Support\CrimeWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Crime Board: where every case sits in the workflow, what is waiting on
 * the signed-in user at their step, and a working quick search.
 *
 * Case rows come from CriminalCaseRepository::getForDataTable(), so the
 * same visibility rule applies as on the case list (a lawyer without
 * cm.admin sees only unassigned + own cases) and the same derived status.
 */
class CrimeBoardController extends Controller
{
    public function index(Request $request, CriminalCaseRepository $cases)
    {
        $user = auth()->user();

        $rows = $cases->getForDataTable()->map(function ($row) {
            $row->stage = CrimeWorkflow::stageFor($row->case_status);
            return $row;
        });

        $stageCounts = collect(CrimeWorkflow::STAGES)->map(
            fn ($stage, $key) => $rows->where('stage', $key)->count()
        );

        $stage = array_key_exists($request->query('stage'), CrimeWorkflow::STAGES) ? $request->query('stage') : null;

        // Outcome of the latest judgment (procedure 14): won = guilty verdict,
        // lost = not guilty / dismissed. Covers every case with that outcome,
        // whether still open, on appeal, returned to the Police or closed.
        $outcomes = [
            'won' => fn ($r) => $r->latest_verdict === 'guilty',
            'lost' => fn ($r) => in_array($r->latest_verdict, ['not_guilty', 'dismissed'], true),
        ];
        $outcome = array_key_exists($request->query('outcome'), $outcomes) ? $request->query('outcome') : null;
        $outcomeCounts = collect($outcomes)->map(fn ($test) => $rows->filter($test)->count());

        if ($outcome) {
            $stage = null;
            $recent = $rows->filter($outcomes[$outcome])->take(100);
        } else {
            $recent = ($stage ? $rows->where('stage', $stage) : $rows)->take(15);
        }

        return view('oag.index', [
            'stages' => CrimeWorkflow::STAGES,
            'stageCounts' => $stageCounts,
            'totalCount' => $rows->count(),
            'activeStage' => $stage,
            'activeOutcome' => $outcome,
            'outcomeCounts' => $outcomeCounts,
            'recent' => $recent,
            'attention' => $this->attentionFor($user, $rows),
            'lawyerCount' => User::role('cm.user')->count(),
            'scopedToOwn' => $user->hasRole('cm.user') && ! $user->hasRole('cm.admin'),
            'search' => $this->search(trim((string) $request->query('q')), $rows),
            'q' => trim((string) $request->query('q')),
        ]);
    }

    /**
     * What is waiting on this user, step by step through the workflow.
     * Each item: [label, count, url, icon].
     */
    private function attentionFor(User $user, Collection $rows): array
    {
        $items = [];
        $stageUrl = fn ($stage) => route('crime.boards.index', ['stage' => $stage]);
        $add = function (string $label, int $count, string $url, string $icon) use (&$items) {
            if ($count > 0) {
                $items[] = compact('label', 'count', 'url', 'icon');
            }
        };

        if ($user->hasAnyRole(\App\Http\Requests\Oag\Crime\CriminalCaseAllocateRequest::ROLES)) {
            $add('Cases to allocate to a lawyer', $rows->where('case_status', 'Pending Allocation')->count(), $stageUrl('allocation'), 'fa-inbox');
            $add('Rejected cases to reallocate', $rows->where('case_status', 'Rejected')->count(), $stageUrl('rejected'), 'fa-exchange-alt');
        }

        if ($user->hasRole('cm.admin')) {
            // Procedure 5-9: the DPP reviews submissions and passes AG returns back to the lawyer.
            $add('Submissions to review (brief and charge)', $rows->where('case_status', 'With DPP')->count(), $stageUrl('dpp'), 'fa-user-tie');
            $add('Returned by the AG — send back to the lawyer', $rows->where('case_status', 'Returned by AG')->count(), $stageUrl('dpp'), 'fa-undo');
            $add('Appeals by the accused to allocate', \App\Models\OAG\Crime\AppealNotice::where('status', 'with_dpp')->count(), route('crime.appeal-notices.index'), 'fa-user-check');
            foreach (AppealAssessment::with('case')->where('status', AppealAssessment::STATUS_ADVISED)->latest('id')->get() as $a) {
                $add('AG advised an appeal — pass to the lawyer: ' . ($a->case->case_name ?? 'case'), 1, route('crime.appeal-assessments.show', $a->id), 'fa-share');
            }
            $add('Finished matters ready to close', $rows->where('can_close', true)->count(), route('crime.criminalCase.index'), 'fa-lock');
            foreach (AppealAssessment::with('case')->where('status', AppealAssessment::STATUS_PENDING_HOD)->latest('id')->get() as $a) {
                $add('Grounds for appeal to review: ' . ($a->case->case_name ?? 'case'), 1, route('crime.appeal-assessments.show', $a->id), 'fa-balance-scale');
            }
        }

        if ($user->hasRole('cm.user')) {
            $mine = $rows->filter(fn ($r) => (int) $r->lawyer_id === (int) $user->id);
            $add('Cases allocated to you to accept or reject', $mine->where('case_status', 'Allocated')->count(), $stageUrl('acceptance'), 'fa-user-check');
            $add('Accepted cases awaiting your case review', $mine->where('case_status', 'Under Review')->count(), $stageUrl('review'), 'fa-clipboard-list');
            $add('Returned by Police for further action', $mine->where('case_status', 'Returned — Further Action Required')->count(), $stageUrl('review'), 'fa-undo');
            $add('Reviewed files to submit to the DPP', $mine->where('case_status', 'Reviewed')->count(), $stageUrl('review'), 'fa-stamp');
            $add('Returned for revision (DPP or AG comments)', $mine->where('case_status', 'Returned for Revision')->count(), $stageUrl('review'), 'fa-undo');
            $add('Dispatched cases to file in court', $mine->where('case_status', 'Dispatched')->count(), $stageUrl('registry'), 'fa-gavel');

            // Procedure 16: grounds for appeal are assessed on a lost case.
            $judgedIds = $mine->whereIn('case_status', ['Judgment — Lost', 'Judgment Delivered'])->pluck('id');
            $assessed = AppealAssessment::whereIn('case_id', $judgedIds)->pluck('case_id');
            $add('Appeals by the accused allocated to you', $mine->where('case_status', 'Appeal Allocated')->count(), route('crime.appeal.index'), 'fa-balance-scale');
            $add('Judgments to assess for grounds of appeal', $judgedIds->diff($assessed)->count(), $stageUrl('court'), 'fa-balance-scale');

            foreach (AppealAssessment::with('case')->where('status', AppealAssessment::STATUS_RETURNED)->where('lawyer_id', $user->id)->get() as $a) {
                $add('Grounds assessment returned: ' . ($a->case->case_name ?? 'case'), 1, route('crime.appeal-assessments.show', $a->id), 'fa-undo');
            }
        }

        if ($user->hasRole('cm.ag')) {
            $add('Cases submitted for your approval', $rows->where('case_status', 'Submitted to AG')->count(), route('crime.ag-reviews.index'), 'fa-stamp');
            // Procedure 16(1): lost cases on which the AG may advise an appeal.
            $add('Lost cases — consider advising an appeal', $rows->filter(fn ($r) => $r->case_status === 'Judgment — Lost' && !$r->latest_assessment_id)->count(), route('crime.boards.index', ['outcome' => 'lost']), 'fa-balance-scale');
            $add('Appeals by the accused to allocate or send to the DPP', \App\Models\OAG\Crime\AppealNotice::where('status', 'with_ag')->count(), route('crime.appeal-notices.index'), 'fa-file-import');
            foreach (AppealAssessment::with('case')->where('status', AppealAssessment::STATUS_PENDING_AG)->latest('id')->get() as $a) {
                $add('Grounds for appeal to confirm: ' . ($a->case->case_name ?? 'case'), 1, route('crime.appeal-assessments.show', $a->id), 'fa-balance-scale');
            }
        }

        if ($user->hasRole('cm.registrar')) {
            $add('AG-approved cases to dispatch to the High Court Registry', $rows->where('case_status', 'AG Approved')->count(), $stageUrl('registry'), 'fa-paper-plane');
            $add('AG-approved files to return to the Police', $rows->where('case_status', 'Approved — Return to Police')->count(), $stageUrl('registry'), 'fa-undo-alt');
            // Procedure 15(1)-(2).
            $add('Won cases to return to the Police', $rows->where('can_return_after_judgment', true)->count(), route('crime.criminalCase.index'), 'fa-undo-alt');
            $add('Judgments to copy for the AG and law librarian', \App\Models\OAG\Crime\CourtCase::whereNotNull('judgment_delivered_date')->whereNull('judgment_copies_distributed_at')
                ->whereHas('case', fn ($q) => $q->where('status', 'accepted'))->count(), route('crime.court-cases.index'), 'fa-copy');
        }

        return $items;
    }

    /**
     * Search cases (number/name), accused and victims. Accused/victims are
     * limited to cases the user can see.
     */
    private function search(string $q, Collection $rows): ?array
    {
        if (mb_strlen($q) < 2) {
            return null;
        }

        $needle = mb_strtolower($q);
        $visibleIds = $rows->pluck('id');

        $cases = $rows->filter(fn ($r) => str_contains(mb_strtolower((string) $r->case_file_number), $needle)
            || str_contains(mb_strtolower((string) $r->case_name), $needle))->take(20);

        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $people = fn ($model) => $model::whereIn('case_id', $visibleIds)
            ->where(fn ($w) => $w->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]))
            ->limit(20)->get(['id', 'case_id', 'first_name', 'last_name']);

        $caseNames = $rows->pluck('case_name', 'id');

        return [
            'cases' => $cases,
            'accused' => $people(Accused::class),
            'victims' => $people(Victim::class),
            'caseNames' => $caseNames,
        ];
    }
}

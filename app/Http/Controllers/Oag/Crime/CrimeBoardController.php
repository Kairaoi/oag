<?php

namespace App\Http\Controllers\Oag\Crime;

use App\Http\Controllers\Controller;
use App\Models\OAG\Crime\Accused;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\Victim;
use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Support\CrimeAttention;
use App\Support\CrimeWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Crime Board: where every case sits in the workflow, what is waiting on
 * the signed-in user at their step, and a working quick search.
 *
 * Case rows come from CriminalCaseRepository::getForDataTable(), so the
 * same visibility rule applies as on the case list (a lawyer who is not
 * also DPP/super_admin sees only unassigned + own cases) and the same derived status.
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

        // Outcome of the case (procedure 14): won = guilty verdict, lost = not
        // guilty / dismissed, unless an appeal changed it. Covers every case with that outcome,
        // whether still open, on appeal, returned to the Police or closed.
        $outcomes = [
            'won' => fn ($r) => ($r->final_result ?? CourtCase::OUTCOME_FOR_VERDICT[$r->latest_verdict] ?? null) === 'win',
            'lost' => fn ($r) => ($r->final_result ?? CourtCase::OUTCOME_FOR_VERDICT[$r->latest_verdict] ?? null) === 'lose',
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
            'attention' => CrimeAttention::for($user, $rows),
            'lawyerCount' => User::role('user')->count(),
            'scopedToOwn' => $user->hasRole('user') && ! $user->hasAnyRole(['dpp', 'super_admin']),
            'search' => $this->search(trim((string) $request->query('q')), $rows),
            'q' => trim((string) $request->query('q')),
        ]);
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

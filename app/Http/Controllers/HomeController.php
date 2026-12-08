<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Support\CrimeAttention;
use App\Support\CrimeWorkflow;

class HomeController extends Controller
{
    /** Roles that work in the criminal workflow. */
    private const CRIME_ROLES = ['registrar', 'dpp', 'ag', 'user', 'super_admin'];

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * The dashboard: what is waiting on the signed-in user, and shortcuts
     * to only the pages their role uses.
     */
    public function index(CriminalCaseRepository $cases)
    {
        $user = auth()->user();
        $inCrime = $user->hasAnyRole(self::CRIME_ROLES);

        $attention = [];
        $myCaseCount = null;
        $recentCases = collect();
        $ownList = $user->hasRole('user') && !$user->hasAnyRole(['dpp', 'super_admin']);
        if ($inCrime) {
            $rows = $cases->getForDataTable();
            $attention = CrimeAttention::for($user, $rows);
            $mine = $rows->filter(fn ($r) => (int) $r->lawyer_id === (int) $user->id);
            if ($user->hasRole('user')) {
                $myCaseCount = $mine->count();
            }
            // A lawyer's own cases; everyone else the most recently registered.
            $recentCases = ($ownList ? $mine : $rows)->take(6)->map(function ($row) {
                $stage = CrimeWorkflow::STAGES[CrimeWorkflow::stageFor($row->case_status)] ?? null;
                $row->stage_color = $stage['color'] ?? 'secondary';
                return $row;
            })->values();
        }

        return view('home', [
            'roleLabel' => $this->roleLabel($user),
            'inCrime' => $inCrime,
            'attention' => $attention,
            'myCaseCount' => $myCaseCount,
            'recentCases' => $recentCases,
            'casesTitle' => $ownList ? 'Your cases' : 'Recent cases',
            'pendingUpdates' => $user->hasAnyRole(['dpp', 'super_admin']) ? $this->pendingDatabaseUpdates() : null,
            'shortcuts' => $inCrime ? $this->shortcutsFor($user) : [],
        ]);
    }

    /**
     * Database updates in the code that have not been run on this server.
     * Null when it cannot be checked: the dashboard must never fail over this.
     */
    private function pendingDatabaseUpdates(): ?array
    {
        return rescue(function () {
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations')]);

            return array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
        });
    }

    private function roleLabel(User $user): ?string
    {
        return match (true) {
            $user->hasRole('super_admin') => 'Administrator',
            $user->hasRole('ag') => 'Attorney General',
            $user->hasRole('dpp') => 'Director of Public Prosecutions',
            $user->hasRole('registrar') => 'Registry',
            $user->hasRole('user') => 'Lawyer',
            default => null,
        };
    }

    /**
     * Shortcuts for this user's role, most-used first. Each: [label, hint, url, icon].
     */
    private function shortcutsFor(User $user): array
    {
        $items = [];
        $add = function (bool $show, string $label, string $hint, string $route, string $icon) use (&$items) {
            if ($show) {
                $items[$route] = ['label' => $label, 'hint' => $hint, 'url' => route($route), 'icon' => $icon];
            }
        };
        $lawyer = $user->hasRole('user');
        $oversight = $user->hasAnyRole(['dpp', 'super_admin']);

        $add($user->can('Create:Case'), 'Register a case', 'New file from the Police', 'crime.criminalCase.create', 'fa-plus-circle');
        $add(true, $lawyer && !$oversight ? 'My cases' : 'All cases', $lawyer && !$oversight ? 'Cases allocated to you' : 'The criminal case register', 'crime.criminalCase.index', 'fa-folder-open');
        // A lawyer's own list and "Waiting on you" already cover the board.
        $add(!$lawyer || $oversight, 'Crime board', 'Where every case sits', 'crime.boards.index', 'fa-columns');
        $add($user->can('DecideAgReview:Case'), 'For your approval', 'Briefs and charges from the DPP', 'crime.ag-reviews.index', 'fa-stamp');
        $add($lawyer || $user->can('Review:Case'), 'Case reviews', 'Evidence findings', 'crime.CaseReview.index', 'fa-clipboard-check');
        $add($lawyer || $user->can('Review:Case'), 'Submissions', 'Files with the DPP and AG', 'crime.ag-reviews.index', 'fa-paper-plane');
        $add($user->can('FileCourtCase:Case'), 'Registry dispatches', 'Charges filed in court', 'crime.registry-dispatches.index', 'fa-truck');
        $add($user->can('FileCourtCase:Case') || $user->can('RecordClosure:Case'), 'Returns to Police', 'Files sent back to the Police', 'crime.police-returns.index', 'fa-undo-alt');
        $add($user->can('RecordCourtCase:Case') || $user->can('FileCourtCase:Case'), 'Court cases', 'Hearings and judgments', 'crime.court-cases.index', 'fa-gavel');
        // Lawyers reach hearings from each court case; the Registry tracks dates.
        $add($user->can('FileCourtCase:Case'), 'Court hearings', 'Upcoming dates', 'crime.court-hearings.index', 'fa-calendar-alt');
        $add($user->can('RecordCourtNotice:Case'), 'Court notices', 'From the pigeon hole', 'crime.court-notices.index', 'fa-envelope-open-text');
        $add($user->canAny(['RecordCourtNotice:Case', 'DecideAppealGrounds:Case', 'AllocateAppeal:Case']), 'Appeals by the accused', 'Lodged by the accused', 'crime.appeal-notices.index', 'fa-file-import');
        $add($lawyer || $user->can('AllocateAppeal:Case'), 'Appeals', 'Appeal cases', 'crime.appeal.index', 'fa-balance-scale');
        $add($user->can('RecordCourtOfAppeal:Case'), 'Court of Appeal', 'Cases taken further', 'crime.courtOfAppeal.index', 'fa-landmark');
        $add($user->can('Create:Case'), 'Victims', 'Victim records', 'crime.victim.index', 'fa-user-shield');
        $add($user->hasAnyRole(['dpp', 'ag', 'registrar', 'super_admin']), 'Reports', 'Statistics and returns', 'crime.reports.index', 'fa-chart-bar');

        return array_values($items);
    }
}

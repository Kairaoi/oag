<?php

namespace App\Support;

use App\Models\OAG\Crime\Accused;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtHearing;
use App\Models\OAG\Crime\CourtOfAppeal;
use App\Models\OAG\Crime\Victim;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The criminal case reports. Every report starts from the same case rows as
 * the case list and Crime Board, so the figures agree with those pages and a
 * lawyer only ever reports on the cases they can open.
 *
 * A report returns: stats [[label, value]], chart [title, [label => number]],
 * columns [key => heading], numeric [keys] and rows (with _case_id to link).
 */
class CrimeReports
{
    /** key => title, description, icon, what the dates filter on, group. */
    public const REPORTS = [
        'monthly' => ['Monthly summary', 'Files received and judgments delivered, month by month.', 'fa-calendar-alt', 'date received for files, and the judgment date for judgments', 'Statistics'],
        'outcomes' => ['Court outcomes', 'Judgments delivered, cases won and lost, and the success rate.', 'fa-gavel', 'judgment date', 'Statistics'],
        'appeals' => ['Appeal results', 'Appeals by the accused and by the Republic, and who won.', 'fa-balance-scale', 'date the appeal was filed or received', 'Statistics'],
        'workload' => ['Lawyer workload', 'How many cases each lawyer has, and where they stand.', 'fa-user-tie', 'date file received', 'Statistics'],
        'offences' => ['Offences', 'How often each offence appears, and domestic violence cases.', 'fa-exclamation-triangle', 'date file received', 'Statistics'],
        'islands' => ['Cases by island', 'Open and closed cases for each island.', 'fa-map-marker-alt', 'date file received', 'Statistics'],
        'cases' => ['Case register', 'Every case with its lawyer, accused and current status.', 'fa-folder-open', 'date file received', 'Lists'],
        'hearings' => ['Hearings and PTC dates', 'Court hearings recorded for each case.', 'fa-clock', 'hearing date', 'Lists'],
        'accused' => ['Accused persons', 'People accused, with gender, age and island.', 'fa-user', 'date file received', 'Lists'],
        'victims' => ['Victims', 'Victims recorded, with gender, age and island.', 'fa-user-shield', 'date file received', 'Lists'],
    ];

    private const VERDICTS = [
        'guilty' => 'Won (guilty)',
        'not_guilty' => 'Lost (not guilty)',
        'dismissed' => 'Lost (dismissed)',
        'withdrawn' => 'Withdrawn',
        'other' => 'Other',
    ];
    private const AFTER_APPEAL = 'Won and lost include appeal results. While an appeal is waiting, the trial result counts.';
    private const UNALLOCATED = 'Not yet allocated';

    private Collection $all;

    public function __construct(CriminalCaseRepository $cases)
    {
        // Two reviews dated the same moment would list a case twice.
        $this->all = $cases->getForDataTable()->unique('id')->values()->each(function ($row) {
            $row->stage = CrimeWorkflow::stageFor($row->case_status);
            $row->is_open = $row->stage !== 'closed';
            $row->lawyer = $row->lawyer_name ?: self::UNALLOCATED;
            $row->island = $row->island_name ?: 'Not recorded';
            $row->result = CaseResult::current($row);
        });
    }

    /** Choices for the filter lists: only values that occur in the cases. */
    public function options(): array
    {
        return [
            'islands' => $this->all->pluck('island')->unique()->sort()->values(),
            'lawyers' => $this->all->pluck('lawyer')->unique()->sort()->values(),
        ];
    }

    public function headline(): array
    {
        $year = now('Pacific/Tarawa')->year;
        $outcomes = $this->outcomes(['from' => "$year-01-01", 'to' => "$year-12-31"])['stats'];

        return [
            ['Cases', $this->all->count()],
            ['Open cases', $this->all->where('is_open', true)->count()],
            ["Judgments in $year", $outcomes[0][1]],
            ["Success rate in $year", $outcomes[3][1]],
        ];
    }

    /** $filters: from, to (Y-m-d), island, lawyer, state (open|closed); all optional. */
    public function run(string $key, array $filters): array
    {
        abort_unless(isset(self::REPORTS[$key]), 404);

        return $this->$key($filters) + ['stats' => [], 'chart' => null, 'numeric' => []];
    }

    /** Cases matching every filter except the dates. */
    private function matching(array $f): Collection
    {
        return $this->all
            ->when($f['island'] ?? null, fn ($c, $v) => $c->where('island', $v))
            ->when($f['lawyer'] ?? null, fn ($c, $v) => $c->where('lawyer', $v))
            ->when($f['state'] ?? null, fn ($c, $v) => $c->where('is_open', $v === 'open'));
    }

    private function received(array $f): Collection
    {
        return $this->matching($f)->filter(fn ($c) => $this->within($c->date_file_received, $f));
    }

    private function within($date, array $f): bool
    {
        $day = $date ? Carbon::parse($date)->toDateString() : null;

        return (empty($f['from']) || ($day && $day >= $f['from']))
            && (empty($f['to']) || ($day && $day <= $f['to']));
    }

    private function judgments(array $f): Collection
    {
        $cases = $this->matching($f)->keyBy('id');

        return CourtCase::whereIn('case_id', $cases->keys())->whereNotNull('judgment_delivered_date')
            ->orderByDesc('judgment_delivered_date')->orderByDesc('id')->get()
            ->filter(fn ($j) => $this->within($j->judgment_delivered_date, $f))
            ->each(function ($j) use ($cases) {
                $row = $cases[$j->case_id];
                $j->setRelation('row', $row);
                // An appeal is against the case's latest judgment.
                $j->is_latest = (int) $row->latest_judged_court_case_id === (int) $j->id;
                // A verdict replaced by a new trial counts as neither won nor lost.
                $j->trial_result = $j->retrial_id ? null : CourtCase::OUTCOME_FOR_VERDICT[$j->verdict] ?? null;
                $j->result = $j->is_latest ? $row->result : $j->trial_result;
            });
    }

    private function successRate(int $won, int $lost): string
    {
        return $won + $lost ? round(100 * $won / ($won + $lost)) . '%' : '—';
    }

    private function day($date): string
    {
        return $date ? Carbon::parse($date)->format('Y-m-d') : '';
    }

    /** Largest first, as label => count. */
    private function tally(Collection $items, $by): array
    {
        return $items->countBy($by)->sortDesc()->all();
    }

    private function monthly(array $f): array
    {
        $month = fn ($date) => Carbon::parse($date)->format('Y-m');
        $received = $this->received($f)->filter(fn ($c) => $c->date_file_received)->groupBy(fn ($c) => $month($c->date_file_received));
        $judged = $this->judgments($f)->groupBy(fn ($j) => $month($j->judgment_delivered_date));

        $months = $received->keys()->merge($judged->keys())->unique()->sort()->values();
        if ($months->isNotEmpty()) {
            // Show quiet months as 0, unless a mistyped year stretches the range.
            $first = Carbon::parse($months->first() . '-01');
            $last = Carbon::parse($months->last() . '-01');
            if ($first->diffInMonths($last) <= 60) {
                for ($months = collect(); $first <= $last; $first->addMonth()) {
                    $months->push($first->format('Y-m'));
                }
            }
        }

        $rows = $months->map(fn ($m) => [
            'month' => Carbon::parse("$m-01")->format('M Y'),
            'received' => count($received[$m] ?? []),
            'judgments' => count($judged[$m] ?? []),
            'won' => collect($judged[$m] ?? [])->where('result', 'win')->count(),
            'lost' => collect($judged[$m] ?? [])->where('result', 'lose')->count(),
        ]);

        return [
            'stats' => [['Files received', $rows->sum('received')], ['Judgments', $rows->sum('judgments')], ['Won', $rows->sum('won')], ['Lost', $rows->sum('lost')]],
            'note' => self::AFTER_APPEAL . ' They are counted in the month of the trial judgment.',
            'chart' => ['Files received each month', $rows->pluck('received', 'month')->all()],
            'columns' => ['month' => 'Month', 'received' => 'Files received', 'judgments' => 'Judgments', 'won' => 'Won', 'lost' => 'Lost'],
            'numeric' => ['received', 'judgments', 'won', 'lost'],
            'rows' => $rows->all(),
        ];
    }

    private function outcomes(array $f): array
    {
        $judgments = $this->judgments($f);
        $verdict = fn ($j) => CourtCase::VERDICTS[$j->verdict] ?? 'Not recorded';
        $label = fn ($j) => match (true) {
            (bool) $j->retrial_id => 'New trial ordered',
            $j->result !== $j->trial_result => ['win' => 'Won on appeal', 'lose' => 'Lost on appeal'][$j->result],
            default => self::VERDICTS[$j->verdict] ?? 'Verdict not recorded',
        };
        $appeal = fn ($j) => match (true) {
            (bool) $j->retrial_id => 'Decided',
            ! $j->is_latest => 'None',
            $j->row->open_appeal_notice_count > 0, $j->row->open_court_of_appeal_count > 0 => 'Waiting',
            $j->row->appeal_count + $j->row->court_of_appeal_count == 0 => 'None',
            default => $j->row->final_result ? 'Decided' : 'Waiting',
        };
        $won = $judgments->where('result', 'win')->count();
        $lost = $judgments->where('result', 'lose')->count();

        return [
            'stats' => [['Judgments', $judgments->count()], ['Won', $won], ['Lost', $lost], ['Success rate', $this->successRate($won, $lost)]],
            'note' => 'Success rate = won ÷ (won + lost). Withdrawn and other outcomes, and verdicts replaced by a new trial, are not counted in it. ' . self::AFTER_APPEAL,
            'chart' => ['Judgments by outcome', $this->tally($judgments, $label)],
            'columns' => ['date' => 'Judgment date', 'file' => 'File no.', 'case' => 'Case', 'court_no' => 'Court case no.', 'lawyer' => 'Lawyer', 'verdict' => 'Trial verdict', 'appeal' => 'Appeal', 'outcome' => 'Result now'],
            'rows' => $judgments->map(fn ($j) => [
                '_case_id' => $j->case_id,
                'date' => $this->day($j->judgment_delivered_date),
                'file' => $j->row->case_file_number,
                'case' => $j->row->case_name,
                'court_no' => $j->high_court_case_number ?: $j->magistrate_court_case_number,
                'lawyer' => $j->row->lawyer,
                'verdict' => $verdict($j),
                'appeal' => $appeal($j),
                'outcome' => $label($j),
            ])->values()->all(),
        ];
    }

    /** Every recorded appeal, at both levels; won and lost are the OAG's. */
    private function appeals(array $f): array
    {
        $cases = $this->matching($f)->keyBy('id');
        $result = function ($a) {
            if (in_array($a->appeal_status, CaseResult::FAILED_APPEAL, true)) {
                return CaseResult::ofFailedAppeal($a->filing_date_source);
            }

            return $a->judgment_delivered_date ? $a->court_outcome : null;
        };
        $load = fn (string $model, string $court) => $model::whereIn('case_id', $cases->keys())->get()
            ->each(function ($a) use ($court, $result) {
                $a->court = $court;
                $a->result = $result($a);
            });
        // toBase(): the two tables' ids overlap, and merging models is by id.
        $appeals = $load(AppealDetail::class, 'First appeal')->toBase()->merge($load(CourtOfAppeal::class, 'Court of Appeal'))
            ->filter(fn ($a) => $this->within($a->appeal_filing_date, $f))
            ->sortByDesc(fn ($a) => $this->day($a->appeal_filing_date))->values();
        $label = fn ($a) => match (true) {
            $a->result !== null => CourtOfAppeal::OUTCOMES[$a->result] ?? ucfirst($a->result),
            (bool) $a->judgment_delivered_date => 'Result not recorded',
            $a->appeal_status === 'appealed' => 'Taken to the Court of Appeal',
            default => 'Waiting',
        };
        $won = $appeals->where('result', 'win')->count();
        $lost = $appeals->where('result', 'lose')->count();

        return [
            'stats' => [['Appeals', $appeals->count()], ['Won', $won], ['Lost', $lost], ['No result yet', $appeals->whereNull('result')->count()]],
            'note' => 'Won and lost are for the OAG: if the accused wins an appeal, it is counted as lost. A case that went to both courts is listed twice.',
            'chart' => ['Appeals by result', $this->tally($appeals, $label)],
            'columns' => ['filed' => 'Filed', 'file' => 'File no.', 'case' => 'Case', 'court' => 'Court', 'by' => 'Who appealed', 'lawyer' => 'Lawyer', 'judged' => 'Judgment date', 'result' => 'Result'],
            'rows' => $appeals->map(fn ($a) => [
                '_case_id' => $a->case_id,
                'filed' => $this->day($a->appeal_filing_date),
                'file' => $cases[$a->case_id]->case_file_number,
                'case' => $cases[$a->case_id]->case_name,
                'court' => $a->court,
                'by' => ['court' => 'The Republic', 'defendant' => 'The accused'][$a->filing_date_source] ?? 'Not recorded',
                'lawyer' => $cases[$a->case_id]->lawyer,
                'judged' => $this->day($a->judgment_delivered_date),
                'result' => $label($a),
            ])->all(),
        ];
    }

    private function breakdown(Collection $cases, string $by): Collection
    {
        return $cases->groupBy($by)->map(fn ($group, $name) => [
            $by => $name,
            'total' => $group->count(),
            'open' => $group->where('is_open', true)->count(),
            'in_court' => $group->where('stage', 'court')->count(),
            'closed' => $group->where('is_open', false)->count(),
            'won' => $group->where('result', 'win')->count(),
            'lost' => $group->where('result', 'lose')->count(),
        ])->sortByDesc('total')->values();
    }

    private const BREAKDOWN = ['total' => 'Cases', 'open' => 'Open', 'in_court' => 'In court', 'closed' => 'Closed', 'won' => 'Won', 'lost' => 'Lost'];

    private function workload(array $f): array
    {
        $cases = $this->received($f);
        $rows = $this->breakdown($cases, 'lawyer');

        return [
            'stats' => [
                ['Cases', $cases->count()],
                ['Open', $cases->where('is_open', true)->count()],
                ['Lawyers with cases', $rows->where('lawyer', '!=', self::UNALLOCATED)->count()],
                [self::UNALLOCATED, $cases->where('lawyer', self::UNALLOCATED)->count()],
            ],
            'note' => self::AFTER_APPEAL,
            'chart' => ['Open cases for each lawyer', $rows->sortByDesc('open')->pluck('open', 'lawyer')->all()],
            'columns' => ['lawyer' => 'Lawyer'] + self::BREAKDOWN,
            'numeric' => array_keys(self::BREAKDOWN),
            'rows' => $rows->all(),
        ];
    }

    private function islands(array $f): array
    {
        $cases = $this->received($f);
        $rows = $this->breakdown($cases, 'island');

        return [
            'stats' => [['Cases', $cases->count()], ['Open', $cases->where('is_open', true)->count()], ['Islands', $rows->where('island', '!=', 'Not recorded')->count()]],
            'note' => self::AFTER_APPEAL,
            'chart' => ['Cases by island', $rows->pluck('total', 'island')->all()],
            'columns' => ['island' => 'Island'] + self::BREAKDOWN,
            'numeric' => array_keys(self::BREAKDOWN),
            'rows' => $rows->all(),
        ];
    }

    private function offences(array $f): array
    {
        $links = DB::table('case_offence')
            ->join('offences', 'offences.id', '=', 'case_offence.offence_id')
            ->leftJoin('offence_categories', 'offence_categories.id', '=', 'offences.offence_category_id')
            ->whereIn('case_offence.case_id', $this->received($f)->pluck('id'))
            ->get(['case_offence.case_id', 'case_offence.is_domestic_violence', 'offences.id as offence_id', 'offences.offence_name', 'offence_categories.category_name'])
            ->each(fn ($l) => $l->category = $l->category_name ?: 'No category');
        $cases = fn ($group) => $group->pluck('case_id')->unique()->count();

        return [
            'stats' => [['Cases with offences', $cases($links)], ['Different offences', $links->pluck('offence_id')->unique()->count()], ['Domestic violence cases', $cases($links->where('is_domestic_violence', 1))]],
            'note' => 'A case with several offences is counted once under each of them.',
            'chart' => ['Cases by offence category', $links->groupBy('category')->map($cases)->sortDesc()->all()],
            'columns' => ['offence' => 'Offence', 'category' => 'Category', 'cases' => 'Cases', 'dv' => 'Domestic violence'],
            'numeric' => ['cases', 'dv'],
            'rows' => $links->groupBy('offence_id')->map(fn ($g) => [
                'offence' => $g[0]->offence_name,
                'category' => $g[0]->category,
                'cases' => $cases($g),
                'dv' => $cases($g->where('is_domestic_violence', 1)),
            ])->sortByDesc('cases')->values()->all(),
        ];
    }

    private function cases(array $f): array
    {
        $cases = $this->received($f);
        $stages = collect(CrimeWorkflow::STAGES)->mapWithKeys(fn ($s, $key) => [$s['label'] => $cases->where('stage', $key)->count()])->filter();

        return [
            'stats' => [['Cases', $cases->count()], ['Open', $cases->where('is_open', true)->count()], ['Closed', $cases->where('is_open', false)->count()]],
            'chart' => ['Where the cases are', $stages->all()],
            'columns' => ['file' => 'File no.', 'case' => 'Case', 'received' => 'Received', 'island' => 'Island', 'lawyer' => 'Lawyer', 'accused' => 'Accused', 'status' => 'Status'],
            'rows' => $cases->sortByDesc('date_file_received')->map(fn ($c) => [
                '_case_id' => $c->id,
                'file' => $c->case_file_number,
                'case' => $c->case_name,
                'received' => $this->day($c->date_file_received),
                'island' => $c->island,
                'lawyer' => $c->lawyer,
                'accused' => $c->accused_names,
                'status' => $c->case_status,
            ])->values()->all(),
        ];
    }

    private function hearings(array $f): array
    {
        $cases = $this->matching($f)->keyBy('id');
        $hearings = CourtHearing::whereIn('case_id', $cases->keys())->orderBy('hearing_date')->get()
            ->filter(fn ($h) => $this->within($h->hearing_date, $f));
        $today = now('Pacific/Tarawa')->toDateString();
        $state = fn ($h) => $h->is_completed ? 'Completed' : ($h->hearing_date->toDateString() < $today ? 'Date passed, not completed' : 'Upcoming');

        return [
            'stats' => [
                ['Hearings', $hearings->count()],
                ['PTCs', $hearings->where('hearing_type', CourtHearing::TYPE_PTC)->count()],
                ['Upcoming', $hearings->filter(fn ($h) => $state($h) === 'Upcoming')->count()],
                ['Date passed, not completed', $hearings->filter(fn ($h) => $state($h) === 'Date passed, not completed')->count()],
            ],
            'chart' => ['Hearings by type', $this->tally($hearings, fn ($h) => $h->typeLabel())],
            'columns' => ['date' => 'Hearing date', 'type' => 'Type', 'file' => 'File no.', 'case' => 'Case', 'lawyer' => 'Lawyer', 'state' => 'State'],
            'rows' => $hearings->map(fn ($h) => [
                '_case_id' => $h->case_id,
                'date' => $this->day($h->hearing_date),
                'type' => $h->typeLabel(),
                'file' => $cases[$h->case_id]->case_file_number,
                'case' => $cases[$h->case_id]->case_name,
                'lawyer' => $cases[$h->case_id]->lawyer,
                'state' => $state($h),
            ])->values()->all(),
        ];
    }

    private function accused(array $f): array
    {
        return $this->people(Accused::class, 'Accused', $f);
    }

    private function victims(array $f): array
    {
        return $this->people(Victim::class, 'Victims', $f);
    }

    private function people(string $model, string $label, array $f): array
    {
        $cases = $this->received($f)->keyBy('id');
        $people = $model::with('island')->whereIn('case_id', $cases->keys())->orderBy('last_name')->orderBy('first_name')->get();
        $group = fn ($p) => match (true) {
            !is_numeric($p->age) => 'Age not recorded',
            $p->age < 18 => 'Under 18',
            $p->age < 25 => '18–24',
            $p->age < 35 => '25–34',
            $p->age < 50 => '35–49',
            default => '50 and over',
        };
        $counts = $people->countBy($group);
        $gender = fn ($g) => $people->filter(fn ($p) => strtolower((string) $p->gender) === $g)->count();

        return [
            'stats' => [[$label, $people->count()], ['Male', $gender('male')], ['Female', $gender('female')], ['Under 18', $counts['Under 18'] ?? 0]],
            'chart' => [$label . ' by age', collect(['Under 18', '18–24', '25–34', '35–49', '50 and over', 'Age not recorded'])
                ->mapWithKeys(fn ($g) => [$g => $counts[$g] ?? 0])->reject(fn ($n, $g) => $n === 0 && ($people->isEmpty() || $g === 'Age not recorded'))->all()],
            'columns' => ['name' => 'Name', 'gender' => 'Gender', 'age' => 'Age', 'island' => 'Island', 'file' => 'File no.', 'case' => 'Case'],
            'numeric' => ['age'],
            'rows' => $people->map(fn ($p) => [
                '_case_id' => $p->case_id,
                'name' => trim($p->first_name . ' ' . $p->last_name),
                'gender' => $p->gender,
                'age' => $p->age,
                'island' => $p->island->island_name ?? '',
                'file' => $cases[$p->case_id]->case_file_number,
                'case' => $cases[$p->case_id]->case_name,
            ])->all(),
        ];
    }
}

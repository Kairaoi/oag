<?php

namespace App\Support;

use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtOfAppeal;

/**
 * Whether the OAG won or lost a case in the end: the trial verdict, unless a
 * later appeal changed it.
 */
class CaseResult
{
    /** For a "pending" appeal the judgment may be in: the result is then court_outcome. */
    public const FAILED_APPEAL = ['dismissed', 'withdrawn'];

    /**
     * 'win', 'lose', or null when it is not known (no verdict, or an appeal
     * whose result is not recorded yet).
     *
     * @param object $r latest_verdict, judged_court_of_appeal_count,
     *   latest_court_of_appeal_outcome, appeal_count, latest_appeal_status,
     *   latest_appeal_judged, latest_appeal_outcome
     */
    public static function final(object $r): ?string
    {
        if ($r->judged_court_of_appeal_count > 0) {
            return in_array($r->latest_court_of_appeal_outcome, ['win', 'lose'], true) ? $r->latest_court_of_appeal_outcome : null;
        }

        $trial = CourtCase::OUTCOME_FOR_VERDICT[$r->latest_verdict] ?? null;
        if ($r->appeal_count == 0 || in_array($r->latest_appeal_status, self::FAILED_APPEAL, true)) {
            return $trial;
        }

        // "appealed": taken on to the Court of Appeal, whose result is not in.
        return $r->latest_appeal_judged && $r->latest_appeal_status !== 'appealed' ? $r->latest_appeal_outcome : null;
    }

    /** The result as it stands now: until an appeal is decided, the trial's. */
    public static function current(object $r): ?string
    {
        return self::final($r) ?? CourtCase::OUTCOME_FOR_VERDICT[$r->latest_verdict] ?? null;
    }

    /**
     * What each court decided, oldest first, including trials replaced by a
     * new one. Each item: court, text, result ('win', 'lose' or null for the
     * OAG) and date (null for an appeal dropped without one).
     */
    public static function history(int $caseId): \Illuminate\Support\Collection
    {
        $items = collect();
        $add = fn ($record, int $step, string $court, string $text, ?string $result, $date) => $items->push((object) [
            'court' => $court, 'text' => $text, 'result' => in_array($result, ['win', 'lose'], true) ? $result : null,
            'date' => $date ? \Carbon\Carbon::parse($date) : null,
            // The current round has no retrial_id and comes last.
            'order' => [$record->retrial_id ?? PHP_INT_MAX, $step, $date ? \Carbon\Carbon::parse($date)->toDateString() : '', $record->id],
        ]);

        foreach (CourtCase::where('case_id', $caseId)->whereNotNull('judgment_delivered_date')->get() as $trial) {
            $add($trial, 1, 'Trial', $trial->verdictLabel() ?? 'Judgment delivered', CourtCase::OUTCOME_FOR_VERDICT[$trial->verdict] ?? null, $trial->judgment_delivered_date);
        }
        foreach ([2 => [AppealDetail::class, 'High Court appeal'], 3 => [CourtOfAppeal::class, 'Court of Appeal']] as $step => [$model, $court]) {
            foreach ($model::where('case_id', $caseId)->get() as $appeal) {
                if (! $result = AppealResult::of($appeal)) {
                    continue;
                }
                $whose = ['court' => 'Our appeal', 'defendant' => "The accused's appeal"][$appeal->filing_date_source] ?? 'The appeal';
                $failed = $result === self::ofFailedAppeal($appeal->filing_date_source);
                $add($appeal, $step, $court, match (true) {
                    $result === 'retrial' => 'New trial ordered',
                    $appeal->appeal_status === 'withdrawn' => "$whose was withdrawn",
                    $whose === 'The appeal' => 'Appeal decided',
                    default => $whose . ($failed ? ' failed' : ' succeeded'),
                }, $result, $appeal->judgment_delivered_date ?? $appeal->appeal_decision_date);
            }
        }

        return $items->sortBy('order')->values();
    }

    /** What a dismissed or withdrawn appeal means for the OAG, by who appealed. */
    public static function ofFailedAppeal(?string $filedBy): ?string
    {
        return ['defendant' => 'win', 'court' => 'lose'][$filedBy] ?? null;
    }
}

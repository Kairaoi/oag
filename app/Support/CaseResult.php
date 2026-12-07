<?php

namespace App\Support;

use App\Models\OAG\Crime\CourtCase;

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

    /** What a dismissed or withdrawn appeal means for the OAG, by who appealed. */
    public static function ofFailedAppeal(?string $filedBy): ?string
    {
        return ['defendant' => 'win', 'court' => 'lose'][$filedBy] ?? null;
    }
}

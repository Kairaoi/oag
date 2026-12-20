<?php

namespace App\Support;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtOfAppeal;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Notifications\AppealNeedsAction;
use App\Repositories\Oag\Crime\CriminalCaseRepository;

/** What follows once a trial or an appeal has ended, and who is told. */
class AppealResult
{
    private const WORDS = ['win' => 'won', 'lose' => 'lost'];

    /** 'win', 'lose' or 'retrial' for the OAG; null until the appeal is decided. */
    public static function of(AppealDetail|CourtOfAppeal|null $appeal): ?string
    {
        if ($appeal && in_array($appeal->appeal_status, CaseResult::FAILED_APPEAL, true)) {
            return CaseResult::ofFailedAppeal($appeal->filing_date_source);
        }

        return $appeal?->judgment_delivered_date ? $appeal->court_outcome : null;
    }

    /** Tells the AG and DPP, and the Registrar when the file goes back to the Police. New trials have their own notice. */
    public static function announce(AppealDetail|CourtOfAppeal $appeal, ?string $before): void
    {
        $result = self::of($appeal);
        if ($result === $before || ! in_array($result, ['win', 'lose'], true) || ! ($case = CriminalCase::find($appeal->case_id))) {
            return;
        }

        $court = $appeal instanceof CourtOfAppeal ? 'Court of Appeal' : 'High Court';
        $message = ($appeal->appeal_status === 'withdrawn' ? "The appeal in the $court was withdrawn" : "The $court decided the appeal")
            . '. Result for the OAG: ' . self::WORDS[$result];
        $row = app(CriminalCaseRepository::class)->getForDataTable()->firstWhere('id', $case->id);
        $url = route('crime.criminalCase.show', $case->id);
        $others = fn (array $roles) => User::role($roles)->get()->where('id', '!=', auth()->id());

        AppealNeedsAction::send($others(['ag', 'dpp']), $case, $message, $url);
        if ($row?->can_return_after_judgment) {
            AppealNeedsAction::send($others(['registrar']), $case, $message . '. The file can go back to the Police', $url);
        }
    }

    /** Tells the AG and DPP how the trial ended, when its verdict is first recorded or changed. */
    public static function announceVerdict(CourtCase $trial, ?string $before): void
    {
        $verdict = $trial->judgment_delivered_date ? $trial->verdict : null;
        if (! $verdict || $verdict === $before || $trial->retrial_id || ! ($case = CriminalCase::find($trial->case_id))) {
            return;
        }

        $result = CourtCase::OUTCOME_FOR_VERDICT[$verdict] ?? null;
        $message = ($before ? 'The verdict was changed to: ' : 'The court gave its judgment. Verdict: ') . $trial->verdictLabel()
            . ($result ? '. Result for the OAG: ' . self::WORDS[$result] : '')
            . ($result === 'lose' && ! $before ? '. The AG decides whether to appeal' : '');

        AppealNeedsAction::send(User::role(['ag', 'dpp'])->get()->where('id', '!=', auth()->id()), $case, $message,
            route('crime.criminalCase.show', $case->id), 'Court result');
    }

    /**
     * Tells the DPP, AG and Registrar that a case is now closed, and why, so
     * all three know however it ended — a pre-court closure (insufficient
     * evidence, procedural error, etc.) as much as one after a trial or appeal.
     * $what says who closed it and how; $reason is the closure reason if known.
     */
    public static function announceClosed(CriminalCase $case, string $what, ?string $reason = null): void
    {
        $appealed = AppealDetail::where('case_id', $case->id)->exists() || CourtOfAppeal::where('case_id', $case->id)->exists();
        $row = app(CriminalCaseRepository::class)->getForDataTable()->firstWhere('id', $case->id);
        $result = self::WORDS[$row?->final_result] ?? null;

        $message = $what
            . ($appealed ? ' after an appeal' : '')
            . ($reason ? '. Reason: ' . $reason : '')
            . ($result ? '. Final result for the OAG: ' . $result : '');

        // The DPP, AG and Registrar all follow a case to its close; the person
        // who closed it is left out, as they already know.
        $recipients = User::role(['ag', 'dpp', 'registrar'])->get()->where('id', '!=', auth()->id());
        AppealNeedsAction::send($recipients, $case, $message, route('crime.criminalCase.show', $case->id), 'Case closed');
    }

    /** The AG's grounds on a case that still need the court's findings, now that the appeal is decided. */
    public static function findingsDue(int $caseId): ?AppealAssessment
    {
        return AppealAssessment::where('case_id', $caseId)->where('has_grounds', true)
            ->whereHas('grounds', fn ($q) => $q->whereNull('court_finding'))
            ->latest('id')->get()->first(fn ($a) => $a->canRecordOutcome());
    }
}

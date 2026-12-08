<?php

namespace App\Support;

use App\Models\OAG\Crime\AppealAssessment;
use App\Models\OAG\Crime\AppealDetail;
use App\Models\OAG\Crime\AppealNotice;
use App\Models\OAG\Crime\CourtCase;
use App\Models\OAG\Crime\CourtOfAppeal;
use App\Models\OAG\Crime\CriminalCase;
use App\Models\User;
use App\Notifications\AppealNeedsAction;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An appeal court can order a new trial. Recording that result opens a new
 * court case, awaiting judgment, and sets the earlier trial and its appeals
 * aside: still on record, but no longer deciding where the case stands.
 * Correcting the result undoes it, until the new trial has a judgment.
 */
class NewTrial
{
    public const OUTCOME = 'retrial';

    private const ROUND = [CourtCase::class, AppealDetail::class, CourtOfAppeal::class, AppealNotice::class, AppealAssessment::class];

    /**
     * Saves an appeal with $save (which returns it) and starts or undoes the
     * new trial its result calls for. $existing is the record being edited.
     */
    public static function saving(int $caseId, ?Model $existing, Closure $save): Model
    {
        $resultBefore = AppealResult::of($existing?->fresh());
        [$appeal, $trial] = DB::transaction(function () use ($caseId, $existing, $save) {
            $case = CriminalCase::lockForUpdate()->findOrFail($caseId);
            $before = $existing?->fresh()?->court_outcome;
            $appeal = $save();
            $case->refresh();
            $ordered = $appeal->court_outcome === self::OUTCOME;
            if ($ordered === ($before === self::OUTCOME)) {
                return [$appeal, null];
            }

            return [$appeal, $ordered ? self::start($case, $appeal) : self::undo($case, $appeal)];
        });

        if ($trial) {
            $users = User::role(['ag', 'dpp', 'registrar'])->get()->merge(User::whereKey($trial->case->lawyer_id)->get())
                ->where('id', '!=', auth()->id());
            AppealNeedsAction::send($users, $trial->case, 'The court ordered a new trial. The case is back in court', route('crime.court-cases.show', $trial->id));
        }

        AppealResult::announce($appeal->fresh(), $resultBefore);

        return $appeal;
    }

    private static function start(CriminalCase $case, Model $appeal): CourtCase
    {
        if ($appeal->retrial_id) {
            self::refuse('A new trial has already been recorded after this appeal.');
        }
        if ($case->status !== 'accepted') {
            self::refuse('This case is not active, so a new trial cannot be recorded on it.');
        }
        $others = fn (string $model) => $model::currentRound()->where('case_id', $case->id)
            ->when($appeal instanceof $model, fn ($q) => $q->whereKeyNot($appeal->id));
        if ($others(AppealDetail::class)->where('appeal_status', 'pending')->whereNull('judgment_delivered_date')->exists()
            || $others(CourtOfAppeal::class)->whereNull('judgment_delivered_date')->exists()
            || $others(AppealNotice::class)->whereIn('status', [AppealNotice::STATUS_WITH_AG, AppealNotice::STATUS_WITH_DPP])->exists()) {
            self::refuse('Another appeal on this case is still waiting. Finish that one first.');
        }

        $earlier = CourtCase::currentRound()->where('case_id', $case->id)->latest('id')->first();
        $trial = CourtCase::create([
            'case_id' => $case->id,
            'charge_file_dated' => $earlier->charge_file_dated ?? $appeal->judgment_delivered_date,
            'created_by' => auth()->id(),
        ]);
        foreach (self::ROUND as $model) {
            $model::currentRound()->where('case_id', $case->id)
                ->when($model === CourtCase::class, fn ($q) => $q->whereKeyNot($trial->id))
                ->update(['retrial_id' => $trial->id]);
        }
        $case->forceFill(['is_on_appeal' => false])->save();

        return $trial;
    }

    private static function undo(CriminalCase $case, Model $appeal): ?CourtCase
    {
        $trial = CourtCase::find($appeal->retrial_id);
        if ($trial && ($trial->judgment_delivered_date || $trial->retrial_id)) {
            self::refuse('The new trial already has a judgment, so this result can no longer be changed.');
        }
        foreach (self::ROUND as $model) {
            $model::where('retrial_id', $appeal->retrial_id)->update(['retrial_id' => null]);
        }
        $trial?->delete();
        // As it was when the appeal was first recorded.
        $open = AppealDetail::currentRound()->where('case_id', $case->id)->whereNotIn('appeal_status', CaseResult::FAILED_APPEAL)->exists();
        $case->forceFill(['is_on_appeal' => $open])->save();

        return null;
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['court_outcome' => $message]);
    }

    /** The appeal whose result ordered this new trial; null for a first trial. */
    public static function orderedBy(CourtCase $trial): ?Model
    {
        return CourtOfAppeal::where('retrial_id', $trial->id)->where('court_outcome', self::OUTCOME)->first()
            ?? AppealDetail::where('retrial_id', $trial->id)->where('court_outcome', self::OUTCOME)->first();
    }
}

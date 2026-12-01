<?php

namespace App\Support;

use App\Models\OAG\Crime\AgReview;
use Illuminate\Validation\Rule;

/**
 * The lawyer's Case Review records the evidence finding and the
 * recommendation; "Submit to DPP" (procedure step 5) then sends it with the
 * brief and charge. Shared rules for both.
 */
class DppSubmission
{
    /** Evidence findings that lead to a recommendation and submission. */
    public static function needsRecommendation(?string $evidenceStatus): bool
    {
        return array_key_exists((string) $evidenceStatus, AgReview::RECOMMENDATIONS_BY_EVIDENCE);
    }

    /**
     * The file is with the DPP or AG, returned by the AG to the DPP, or
     * approved: the lawyer's review is locked until it comes back.
     */
    public static function isLocked(int $caseId): bool
    {
        $active = "'" . implode("','", AgReview::ACTIVE_STATUSES) . "'";

        return AgReview::where('case_id', $caseId)
            ->whereRaw(AgReview::EFFECTIVE_STATUS_SQL . " IN ($active)")
            ->exists();
    }

    /** Case Review rule: a recommendation that fits the evidence finding. */
    public static function recommendationRule(?string $evidenceStatus, bool $applies = true): array
    {
        $allowed = AgReview::RECOMMENDATIONS_BY_EVIDENCE[$evidenceStatus] ?? [];

        return [Rule::requiredIf($applies && self::needsRecommendation($evidenceStatus)), 'nullable', Rule::in($allowed)];
    }

    public const MESSAGES = [
        'recommendation.required' => 'Choose your recommendation for this finding.',
        'recommendation.in' => 'That recommendation does not match the evidence finding.',
    ];
}

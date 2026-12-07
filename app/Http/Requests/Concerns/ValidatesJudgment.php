<?php

namespace App\Http\Requests\Concerns;

use App\Models\OAG\Crime\CourtCase;

/** The judgment part of a court case, shared by the create and edit forms. */
trait ValidatesJudgment
{
    /** Guilty is a win, not guilty or dismissed a loss; otherwise the lawyer chooses. */
    protected function prepareForValidation(): void
    {
        $verdict = $this->input('verdict');
        if (is_string($verdict) && isset(CourtCase::OUTCOME_FOR_VERDICT[$verdict])) {
            $this->merge(['court_outcome' => CourtCase::OUTCOME_FOR_VERDICT[$verdict]]);
        } elseif (! $this->has('court_outcome')) {
            // The form does not send it when there is no verdict: clear it.
            $this->merge(['court_outcome' => null]);
        }
    }

    /** @param string $chargeFiled the date the charge was filed, or the field holding it */
    protected function judgmentRules(string $chargeFiled): array
    {
        return [
            'verdict' => 'required_with:judgment_delivered_date,court_outcome|nullable|in:' . implode(',', array_keys(CourtCase::VERDICTS)),
            'judgment_delivered_date' => 'bail|required_with:verdict|nullable|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString()
                . '|after_or_equal:' . $chargeFiled,
            'court_outcome' => 'nullable|in:win,lose',
        ];
    }

    public function messages(): array
    {
        return [
            'appeal_deadline.after_or_equal' => 'The last day to appeal cannot be before the judgment.',
            'verdict.required_with' => 'Choose the verdict as well, or leave the whole judgment blank until it is delivered.',
            'judgment_delivered_date.required_with' => 'Enter the date the judgment was delivered.',
            'judgment_delivered_date.before_or_equal' => 'The judgment date cannot be in the future.',
            'judgment_delivered_date.after_or_equal' => 'The judgment date cannot be before the charge was filed.',
        ];
    }
}

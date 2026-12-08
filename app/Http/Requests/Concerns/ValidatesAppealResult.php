<?php

namespace App\Http\Requests\Concerns;

/** The result of an appeal or Court of Appeal matter. */
trait ValidatesAppealResult
{
    /** @param string|null $filedField the field holding the filing date, when one is given */
    protected function appealJudgmentDateRule(?string $filedField): string
    {
        // Without its date a result would leave the case waiting for the court. A
        // dismissed or withdrawn appeal is finished by its status alone.
        $failed = in_array($this->input('appeal_status'), \App\Support\CaseResult::FAILED_APPEAL, true);

        return 'bail|required_if:court_outcome,retrial|' . ($failed ? '' : 'required_with:court_outcome|') . 'nullable|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString()
            . ($filedField && $this->filled($filedField) ? '|after_or_equal:' . $filedField : '');
    }

    public function messages(): array
    {
        return [
            'court_outcome.required_with' => 'Choose whether the OAG won or lost the appeal, or a new trial was ordered.',
            'court_outcome.in' => 'Choose the result of the appeal from the list.',
            'appeal_status.in' => 'If this court ordered a new trial, choose "In this court".',
            'judgment_delivered_date.required_if' => 'Enter the date the court ordered the new trial.',
            'judgment_delivered_date.required_with' => 'Enter the date the appeal judgment was delivered.',
            'judgment_delivered_date.before_or_equal' => 'The judgment date cannot be in the future.',
            'judgment_delivered_date.after_or_equal' => 'The judgment date cannot be before the appeal was filed.',
        ];
    }
}

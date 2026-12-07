<?php

namespace App\Http\Requests\Oag\Crime;

use App\Models\OAG\Crime\AppealDetail;
use App\Support\CaseResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppealDetailUpdateRequest extends FormRequest
{
    use \App\Http\Controllers\Concerns\AuthorizesCriminalCase;
    use \App\Http\Requests\Concerns\ValidatesAppealResult;

    /**
     * Closing a pre-existing gap — edit/update had no role check at all
     * (create/store already required the lawyer role).
     */
    public function authorize(): bool
    {
        abort_unless($this->user()->hasRole('user'), 403);

        // Only the lawyer on the case: the result decides how the case ends.
        if ($case = AppealDetail::find($this->route('appeal'))?->case) {
            $this->assertCanActOnCase($case, $this->user());
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (in_array($this->input('appeal_status'), CaseResult::FAILED_APPEAL, true)) {
            $this->merge(['court_outcome' => CaseResult::ofFailedAppeal(
                $this->input('filing_date_source') ?? AppealDetail::find($this->route('appeal'))?->filing_date_source
            )]);
        }
    }

    /**
     * Switching an existing appeal to "Republic is appellant" is held to the
     * same grounds-confirmed rule as filing one. Appeals already recorded as
     * the Republic's are left editable, so legacy records aren't locked out.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty() || $this->input('filing_date_source') !== 'court') {
                return;
            }

            $appeal = \App\Models\OAG\Crime\AppealDetail::find($this->route('appeal'));
            if (! $appeal || $appeal->filing_date_source === 'court') {
                return;
            }

            if (! $this->hasAgConfirmedGroundsForAppeal((int) $appeal->case_id)) {
                $validator->errors()->add('filing_date_source', $this->groundsNotConfirmedMessage());
            }
        });
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'high_court_case_number' => 'nullable|string|max:255',
            'magistrate_court_case_number' => 'nullable|string|max:255',
            'appeal_case_number' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('appeal_details', 'appeal_case_number')->ignore($this->route('appeal'))->whereNull('deleted_at'),
            ],
            'appeal_filing_date' => 'nullable|date',
            'filing_date_source' => 'nullable|in:court,defendant',
            // A new trial is ordered by this court, so the appeal has not gone on.
            'appeal_status' => 'required|in:' . ($this->input('court_outcome') === 'retrial' ? 'pending' : 'pending,appealed,dismissed,withdrawn'),
            // appeal_grounds is read-only now (see AppealAssessment grounds)
            'court_outcome' => 'required_with:judgment_delivered_date|nullable|in:win,lose,retrial',
            'judgment_delivered_date' => (in_array($this->input('appeal_status'), CaseResult::FAILED_APPEAL, true) ? '' : 'required_with:court_outcome|')
                . $this->appealJudgmentDateRule('appeal_filing_date'),
            'appeal_decision' => 'nullable|string',
            'appeal_decision_date' => 'nullable|date',
        ];
    }
}

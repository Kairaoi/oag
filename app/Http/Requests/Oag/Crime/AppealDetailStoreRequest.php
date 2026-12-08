<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Support\CaseResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppealDetailStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase;
    use \App\Http\Requests\Concerns\ValidatesAppealResult;

    public function authorize(): bool
    {
        abort_unless($this->user()->hasRole('user'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCanActOnCase($case, $this->user());
        $this->assertCaseIsActionable($case);
        $this->assertAgHasApprovedCase($case);
        $this->assertJudgmentDeliveredForAppeal($case);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (in_array($this->input('appeal_status'), CaseResult::FAILED_APPEAL, true)) {
            $this->merge(['court_outcome' => CaseResult::ofFailedAppeal($this->input('filing_date_type'))]);
        }
    }

    /**
     * "Appellant" (filing_date_type = court) means the Republic is appealing,
     * which needs the AG's confirmation of grounds on record first.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Procedure 15(3): the accused's appeal is registered by the law
            // clerk and allocated by the AG or DPP before a lawyer handles it.
            if ($this->input('filing_date_type') === 'defendant') {
                if (! $this->hasAllocatedAppealNotice((int) $this->input('case_id'))) {
                    $validator->errors()->add('filing_date_type', 'An appeal by the accused must first be recorded by the Registry and allocated by the AG or DPP (Appeals by the Accused).');
                }
                return;
            }

            if ($this->input('filing_date_type') !== 'court') {
                return;
            }

            if (! $this->hasAgConfirmedGroundsForAppeal((int) $this->input('case_id'))) {
                $validator->errors()->add('filing_date_type', $this->groundsNotConfirmedMessage());
            }
        });
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_id' => 'required|exists:cases,id',
            'high_court_case_number' => 'nullable|string|max:255',
            'magistrate_court_case_number' => 'nullable|string|max:255',
            'appeal_case_number' => [
                'required',
                'string',
                Rule::unique('appeal_details', 'appeal_case_number')->whereNull('deleted_at'),
            ],
            'filing_date_type' => 'required|in:court,defendant',
            'filing_date_value' => 'required|date',
            // Usually not known when the appeal is first recorded.
            'court_outcome' => 'required_with:judgment_delivered_date|nullable|in:win,lose,retrial',
            'judgment_delivered_date' => $this->appealJudgmentDateRule('filing_date_value'),
            // A new trial is ordered by this court, so the appeal has not gone on.
            'appeal_status' => 'required|in:' . ($this->input('court_outcome') === 'retrial' ? 'pending' : 'pending,appealed,dismissed,withdrawn'),
            'decision_principle_established' => 'nullable|string',
        ];
    }
}

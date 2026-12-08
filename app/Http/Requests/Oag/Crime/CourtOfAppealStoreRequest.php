<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Http\FormRequest;

class CourtOfAppealStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase;
    use \App\Http\Requests\Concerns\ValidatesAppealResult;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('RecordCourtOfAppeal:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCanActOnCase($case, $this->user());
        $this->assertCaseIsActionable($case);
        $this->assertAgHasApprovedCase($case);
        $this->assertJudgmentDeliveredForAppeal($case, allowAppealJudgment: true);
        $this->assertCourtOfAppealCleared($case);

        return true;
    }

    /** Straight from the judgment, the party named must be cleared to appeal, as in the High Court. */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $caseId = (int) $this->input('case_id');
            if ($validator->errors()->isNotEmpty() || \App\Models\OAG\Crime\AppealDetail::currentRound()->where('case_id', $caseId)->exists()) {
                return;
            }
            if ($this->input('filing_date_source') === 'defendant' && ! $this->hasAllocatedAppealNotice($caseId)) {
                $validator->errors()->add('filing_date_source', 'An appeal by the accused must first be recorded by the Registry and allocated by the AG or DPP (Appeals by the Accused).');
            } elseif ($this->input('filing_date_source') === 'court' && ! $this->hasAgConfirmedGroundsForAppeal($caseId)) {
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
            'case_id' => 'required|exists:cases,id',
            'appeal_case_number' => 'nullable|string|max:255',
            'appeal_filing_date' => 'required|date',
            // Who took it to the Court of Appeal: the Republic or the accused.
            'filing_date_source' => 'required|in:court,defendant',
            'judgment_delivered_date' => $this->appealJudgmentDateRule('appeal_filing_date'),
            // The last court's result decides whether the case was won.
            'court_outcome' => 'required_with:judgment_delivered_date|nullable|in:win,lose,retrial',
            'decision_principle_established' => 'nullable|string',
        ];
    }
}

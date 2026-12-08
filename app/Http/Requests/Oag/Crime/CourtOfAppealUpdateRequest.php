<?php

namespace App\Http\Requests\Oag\Crime;

use Illuminate\Foundation\Http\FormRequest;

class CourtOfAppealUpdateRequest extends FormRequest
{
    use \App\Http\Requests\Concerns\ValidatesAppealResult;

    /** The lawyer on the case, or the DPP: the same people who are offered Edit. */
    public function authorize(): bool
    {
        $record = \App\Models\OAG\Crime\CourtOfAppeal::find($this->route('courtOfAppeal'));
        abort_if(! $record, 404);

        return $record->canBeEditedBy($this->user());
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'appeal_case_number' => 'nullable|string|max:255',
            'appeal_filing_date' => 'required|date',
            'filing_date_source' => 'required|in:court,defendant',
            'judgment_delivered_date' => $this->appealJudgmentDateRule('appeal_filing_date'),
            // The last court's result decides whether the case was won.
            'court_outcome' => 'required_with:judgment_delivered_date|nullable|in:win,lose,retrial',
            'decision_principle_established' => 'nullable|string',
        ];
    }
}

<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Requests\Concerns\ValidatesJudgment;
use Illuminate\Foundation\Http\FormRequest;

class CourtCaseUpdateRequest extends FormRequest
{
    use ValidatesJudgment;

    /** Who may edit is checked in CourtCaseController (CourtCase::canBeEditedBy). */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->judgmentRules('charge_file_dated') + [
            'case_id' => 'nullable',
            'appeal_deadline' => 'nullable|date' . ($this->filled('judgment_delivered_date') ? '|after_or_equal:judgment_delivered_date' : ''),
            'charge_file_dated' => 'required|date',
            'high_court_case_number' => 'nullable|string|max:255',
            'magistrate_court_case_number' => 'nullable|string|max:255',
            'decision_principle_established' => 'nullable|string',
            'is_appealed' => 'nullable|boolean',
        ];
    }
}

<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use Illuminate\Foundation\Http\FormRequest;

class CourtOfAppealUpdateRequest extends FormRequest
{
    use AuthorizesCriminalCase;
    use \App\Http\Requests\Concerns\ValidatesAppealResult;

    /**
     * Closing a pre-existing gap — edit/update had no role check at all
     * (create/store already required RecordCourtOfAppeal:Case).
     */
    public function authorize(): bool
    {
        abort_unless($this->user()->can('RecordCourtOfAppeal:Case'), 403);

        // Only the lawyer on the case (or a DPP who is also a lawyer).
        $record = \App\Models\OAG\Crime\CourtOfAppeal::find($this->route('courtOfAppeal'));
        $case = $record ? \App\Models\OAG\Crime\CriminalCase::find($record->case_id) : null;
        if ($case) {
            $this->assertCanActOnCase($case, $this->user());
        }

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'appeal_case_number' => 'nullable|string',
            'appeal_filing_date' => 'required|date',
            'filing_date_source' => 'required|string',
            'judgment_delivered_date' => $this->appealJudgmentDateRule('appeal_filing_date'),
            // The last court's result decides whether the case was won.
            'court_outcome' => 'required_with:judgment_delivered_date|nullable|in:win,lose,retrial',
            'decision_principle_established' => 'nullable|string',
        ];
    }
}

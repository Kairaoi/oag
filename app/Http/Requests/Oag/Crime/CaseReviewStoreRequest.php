<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class CaseReviewStoreRequest extends FormRequest
{
    use AuthorizesCriminalCase;

    public function authorize(): bool
    {
        abort_unless($this->user()->hasRole('user'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        $this->assertCanActOnCase($case, $this->user());
        abort_unless($case->status === 'accepted', 403, 'This case must be accepted before it can be reviewed.');
        $this->assertCaseIsActionable($case);

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['recommendation' => \App\Support\DppSubmission::recommendationFor(
            $this->input('evidence_status'), $this->input('recommendation')
        )]);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Charges must be complete only when charging; a draft left over from
        // "Still reviewing" may be half filled in.
        $draft = $this->input('evidence_status') !== 'sufficient_evidence';

        return [
            'case_id' => 'required|exists:cases,id',
            'evidence_status' => 'required|in:pending_review,sufficient_evidence,insufficient_evidence,returned_to_police',
            'review_date' => 'required|date',
            'reason_for_closure_id' => 'required_if:evidence_status,insufficient_evidence,returned_to_police|nullable|exists:reasons_for_closure,id',
            // Optional detail of a recommended closure; the DPP and AG decide (procedure step 11).
            'closure_decision' => 'nullable|in:nfa,nolle_prosequi',
            'offences' => 'required_if:evidence_status,sufficient_evidence|nullable|array',
            'progress_notes' => 'nullable|string|max:10000',
            'offences.*.offence_name' => ($draft ? '' : 'required_with:offences.*.category_id|') . 'nullable|string|max:255',
            'offences.*.category_id' => ($draft ? '' : 'required_with:offences.*.offence_name|') . 'nullable|exists:offence_categories,id',
            'offences.*.domestic_violence' => 'nullable|boolean',
            // Per-count statute and particulars for the charge document.
            'offences.*.statute_reference' => 'nullable|string|max:255',
            'offences.*.particulars' => 'nullable|string',
            // Superseded by the per-count particulars above (charge document).
            'offence_particulars' => 'nullable|string',
            // The lawyer's recommendation is part of the review (procedure 5,
            // 11, 12); "Submit to DPP" then sends it with the brief and charge.
            'recommendation' => \App\Support\DppSubmission::recommendationRule($this->input('evidence_status')),
        ];
    }

    public function messages(): array
    {
        return [
            'reason_for_closure_id.required_if' => 'Please select a reason.',
        ] + \App\Support\DppSubmission::MESSAGES;
    }

    /**
     * "offences" being present and non-empty (per rules() above) isn't
     * enough on its own — a row can exist with both offence_name and
     * category_id left blank, which previously let a review save as
     * "Sufficient Evidence" with nothing actually charged (see the case
     * this closed off: a review saved with offence_particulars filled in
     * but zero rows ever synced to case_offence). This requires at least
     * one row to be genuinely filled in.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! \App\Models\OAG\Crime\ReasonsForClosure::fitsFinding($this->input('reason_for_closure_id'), $this->input('evidence_status'))) {
                $validator->errors()->add('reason_for_closure_id', 'That reason ends the case. Choose "Close the file" as your finding, or pick another reason.');
            }

            if ($this->input('evidence_status') !== 'sufficient_evidence') {
                return;
            }

            $rows = collect($this->input('offences', []))->filter(function ($row) {
                return trim($row['offence_name'] ?? '') !== '' && !empty($row['category_id']);
            });

            if ($rows->isEmpty()) {
                $validator->errors()->add('offences', 'Please charge at least one offence, with a category selected, before submitting.');
            }
        });
    }
}

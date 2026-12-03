<?php

namespace App\Http\Requests\Oag\Crime;

use App\Models\OAG\Crime\AgReview;
use Illuminate\Foundation\Http\FormRequest;

class AgReviewUpdateRequest extends FormRequest
{
    private ?AgReview $agReview = null;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('DecideAgReview:Case'), 403);

        $this->agReview = AgReview::find($this->route('ag_review'));
        abort_if($this->agReview && !$this->agReview->isPending(), 403, 'This file is not waiting for the AG\'s decision.');

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $prosecution = $this->agReview?->isProsecution() ?? false;

        return [
            'ag_decision' => 'required|in:approved,rejected',
            'decision_date' => 'required|date',
            // A return goes to the DPP and then the lawyer, who need to know
            // what to work on (procedure step 9).
            'ag_comments' => 'required_if:ag_decision,rejected|nullable|string|max:5000',
            // Procedure step 10: the AG signs the charge when approving a
            // prosecution.
            'charge_signed' => $prosecution ? 'accepted_if:ag_decision,approved' : 'nullable',
            'signed_charge_file' => ['nullable', 'file', 'max:20480', new \App\Rules\CaseDocument],
        ];
    }

    public function messages(): array
    {
        return [
            'ag_comments.required_if' => 'Add your comments for the DPP and the lawyer when returning the file.',
            'charge_signed.accepted_if' => 'Confirm that you have signed the charge.',
        ];
    }
}

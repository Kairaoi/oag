<?php

namespace App\Http\Requests\Oag\Crime;

use Illuminate\Foundation\Http\FormRequest;

class AgReviewUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->user()->hasRole('cm.ag'), 403);

        $agReview = \App\Models\OAG\Crime\AgReview::find($this->route('ag_review'));
        abort_if($agReview && !$agReview->isPending(), 403, 'This AG decision has already been recorded and cannot be changed.');

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ag_decision' => 'required|in:approved,rejected',
            'decision_date' => 'required|date',
            'ag_comments' => 'nullable|string',
        ];
    }
}

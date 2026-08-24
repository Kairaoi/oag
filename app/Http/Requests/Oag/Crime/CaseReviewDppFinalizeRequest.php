<?php

namespace App\Http\Requests\Oag\Crime;

use Illuminate\Foundation\Http\FormRequest;

class CaseReviewDppFinalizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->user()->can('Review:Case'), 403);

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => 'required|in:finalized,returned_for_revision',
            'dpp_comments' => 'required_if:decision,returned_for_revision|nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'dpp_comments.required_if' => 'Please explain what needs revising before returning this brief to the lawyer.',
        ];
    }
}

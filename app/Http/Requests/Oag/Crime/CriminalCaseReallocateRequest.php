<?php

namespace App\Http\Requests\Oag\Crime;

use App\Models\OAG\Crime\CriminalCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CriminalCaseReallocateRequest extends FormRequest
{
    private ?CriminalCase $case = null;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('Reallocate:Case'), 403, 'Unauthorized action.');
        $this->case = CriminalCase::findOrFail($this->route('id'));
        abort_unless($this->case->canChangeLawyer(), 403, CriminalCase::CANNOT_CHANGE_LAWYER);

        return true;
    }

    public function rules(): array
    {
        return [
            // A lawyer who rejected the case may be given it again.
            'to_lawyer_id' => ['required', 'exists:users,id,blocked_at,NULL', new \App\Rules\UserHasRole('user'),
                Rule::notIn($this->case->status === 'rejected' ? [] : [$this->case->lawyer_id])],
            'reallocation_reason' => 'required|string',
            'reallocation_date' => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
        ];
    }

    public function messages(): array
    {
        return [
            'to_lawyer_id.required' => 'Choose the new lawyer.',
            'to_lawyer_id.not_in' => 'This lawyer already has the case. Choose another lawyer.',
            'reallocation_reason.required' => 'Say why the lawyer is changing.',
            'reallocation_date.before_or_equal' => 'The date cannot be in the future.',
        ];
    }
}

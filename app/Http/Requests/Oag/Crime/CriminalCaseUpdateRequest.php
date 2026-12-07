<?php

namespace App\Http\Requests\Oag\Crime;

use App\Http\Controllers\Concerns\AuthorizesCriminalCase;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CriminalCaseUpdateRequest extends FormRequest
{
    use AuthorizesCriminalCase;

    public function authorize(): bool
    {
        $case = app(CriminalCaseRepository::class)->getById($this->route('criminalCase'));

        // Case-not-found is handled by the controller's own redirect, not a 403.
        if (!$case) {
            return true;
        }

        abort_unless($case->canBeEditedBy($this->user()), 403, 'Only the Registrar (until a lawyer accepts the case) or the DPP can edit case details.');
        $this->assertCaseIsActionable($case);

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_file_number'      => [
                'bail', 'required', 'string', 'max:255',
                Rule::unique('cases', 'case_file_number')->ignore($this->route('criminalCase')),
                new \App\Rules\PoliceFileNumberNotTaken($this->route('criminalCase')),
            ],
            'date_file_received'    => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            'case_name'             => ['required', 'string', 'max:255', 'not_regex:/^\s*republic\s+vs?\.?\s*$/i'],
            'date_of_incident'      => 'nullable|date|before_or_equal:date_file_received',
            'date_file_closed'      => 'nullable|date',
            'reason_for_closure_id' => 'nullable|exists:reasons_for_closure,id',
            // The lawyer is assigned only by Allocate / Reallocate (DPP or
            // Case Allocator, procedure step 4), never through Edit.
            'lawyer_id'             => ['prohibited'],
            'island_id'             => 'required|exists:islands,id',
            'court_case_number'     => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'case_file_number.unique' => 'Another case already has this Police file number.',
            'date_file_received.before_or_equal' => 'The date received cannot be in the future.',
            'case_name.not_regex' => 'Add the accused\'s name after "Republic vs".',
            'date_of_incident.before_or_equal' => 'The incident date cannot be after the date the file was received.',
        ];
    }
}

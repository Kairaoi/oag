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

        abort_unless($case->canBeEditedBy($this->user()), 403, 'You are not allowed to edit this case.');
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
                'required', 'string', 'max:255',
                Rule::unique('cases', 'case_file_number')->ignore($this->route('criminalCase')),
            ],
            'date_file_received'    => 'required|date',
            'case_name'             => 'required|string|max:255',
            'date_of_incident'      => 'nullable|date',
            'date_file_closed'      => 'nullable|date',
            'reason_for_closure_id' => 'nullable|exists:reasons_for_closure,id',
            // The lawyer is assigned only by Allocate / Reallocate (DPP or
            // Case Allocator, procedure step 4), never through Edit.
            'lawyer_id'             => ['prohibited'],
            'island_id'             => 'required|exists:islands,id',
            'court_case_number'     => 'nullable|string|max:255',
        ];
    }
}

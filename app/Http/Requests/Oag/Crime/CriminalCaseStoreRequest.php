<?php

namespace App\Http\Requests\Oag\Crime;

use Illuminate\Foundation\Http\FormRequest;

class CriminalCaseStoreRequest extends FormRequest
{
    /**
     * Procedure step 1-2: criminal case files are received from the Police
     * only by the law clerk (Registrar, Create:Case), who stamps and records
     * them. The DPP, lawyers, the AG and other staff cannot register a file;
     * the AG can still see every recorded file.
     */
    public function authorize(): bool
    {
        return $this->user()->can('Create:Case');
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_file_number'      => ['bail', 'required', 'string', 'max:255', 'unique:cases,case_file_number', new \App\Rules\PoliceFileNumberNotTaken],
            'date_file_received'    => 'required|date|before_or_equal:' . now('Pacific/Tarawa')->toDateString(),
            // "Republic vs" alone is the form's starting text, not a name.
            'case_name'             => ['required', 'string', 'max:255', 'not_regex:/^\s*republic\s+vs?\.?\s*$/i'],
            // The incident happened before the file reached the OAG.
            'date_of_incident'      => 'nullable|date|before_or_equal:date_file_received',
            'date_file_closed'      => 'nullable|date',
            'reason_for_closure_id' => 'nullable|exists:reasons_for_closure,id',
            // A new case waits for allocation by the DPP or Case Allocator
            // (procedure steps 3-4); it is never registered pre-assigned.
            'lawyer_id'             => ['prohibited'],
            'island_id'             => 'required|exists:islands,id',
            'court_case_number'     => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'case_file_number.unique' => 'A case with this Police file number is already registered.',
            'date_file_received.before_or_equal' => 'The date received cannot be in the future.',
            'case_name.not_regex' => 'Add the accused\'s name after "Republic vs".',
            'date_of_incident.before_or_equal' => 'The incident date cannot be after the date the file was received.',
        ];
    }
}

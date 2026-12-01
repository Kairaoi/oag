<?php

namespace App\Http\Requests\Oag\Crime;

use Illuminate\Foundation\Http\FormRequest;

class CriminalCaseStoreRequest extends FormRequest
{
    /**
     * Procedure step 1-2: criminal case files are received from the Police
     * only by the law clerk (Registrar, cm.registrar), who stamps and records
     * them. The DPP, lawyers, the AG and other staff cannot register a file;
     * the AG can still see every recorded file.
     */
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(self::ROLES);
    }

    public const ROLES = ['cm.registrar'];

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_file_number'      => 'required|string|max:255|unique:cases,case_file_number',
            'date_file_received'    => 'required|date',
            'case_name'             => 'required|string|max:255',
            'date_of_incident'      => 'nullable|date',
            'date_file_closed'      => 'nullable|date',
            'reason_for_closure_id' => 'nullable|exists:reasons_for_closure,id',
            // A new case waits for allocation by the DPP or Case Allocator
            // (procedure steps 3-4); it is never registered pre-assigned.
            'lawyer_id'             => ['prohibited'],
            'island_id'             => 'required|exists:islands,id',
            'court_case_number'     => 'nullable|string|max:255',
        ];
    }
}

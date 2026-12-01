<?php

namespace App\Http\Requests\Oag\Crime;

use Illuminate\Foundation\Http\FormRequest;

class CriminalCaseStoreRequest extends FormRequest
{
    /**
     * Registering a case file is for criminal case-management staff: the
     * Registry (cm.registrar, its main job), HOD (cm.admin) and lawyers
     * (cm.user). Other logged-in staff (e.g. Civil/Legal/Drafting only, or
     * the AG reviewer) cannot.
     */
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(self::ROLES);
    }

    public const ROLES = ['cm.registrar', 'cm.admin', 'cm.user'];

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

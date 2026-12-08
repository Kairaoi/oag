<?php

namespace App\Http\Requests\Oag\Crime;

use App\Models\OAG\Crime\CourtHearing;
use App\Repositories\Oag\Crime\CriminalCaseRepository;
use App\Repositories\Oag\Crime\RegistryDispatchRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourtNoticeStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless($this->user()->can('RecordCourtNotice:Case'), 403);

        $case = app(CriminalCaseRepository::class)->getById($this->input('case_id'));

        // A missing case is handled by the controller's own abort_if(!$case, 404).
        if (!$case) {
            return true;
        }

        abort_unless(
            app(RegistryDispatchRepository::class)->hasDispatch($case->id),
            403,
            'This case has not yet been filed in Court.'
        );

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'case_id' => 'required|exists:cases,id',
            'notice_type' => 'required|string|max:255',
            'notice_details' => 'nullable|string',
            // The court date goes into the hearings list, with the type of hearing.
            'hearing_date' => 'exclude_unless:notice_type,PTC,Hearing Notice|required|date',
            'hearing_type' => ['exclude_unless:notice_type,Hearing Notice', 'required', Rule::in(array_keys(CourtHearing::TYPES))],
            'received_at' => 'required|date',
        ];
    }

    public function attributes(): array
    {
        return ['hearing_date' => 'court date', 'hearing_type' => 'type of hearing'];
    }
}
